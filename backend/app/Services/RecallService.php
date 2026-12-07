<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Jobs\SendRecallNotices;
use App\Models\Buyer;
use App\Models\Recall;
use App\Models\RecallNotice;
use App\Models\UsageEvent;
use App\Models\Warranty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Targeted recalls: criteria → affected warranties (active and expired),
 * preview, publication with notices sent by queue in batches, tracking.
 */
class RecallService
{
    public const CRITERIA_KEYS = ['product_model_ids', 'batches', 'serial_from', 'serial_to', 'manufactured_from', 'manufactured_to'];

    public function __construct(private BuyerNotifier $notifier, private SerialValidator $serials)
    {
    }

    /** Cleans the criteria array; at least one criterion is required. */
    public function normalizeCriteria(array $criteria): array
    {
        $out = [];
        $ids = array_values(array_unique(array_map('intval', (array) ($criteria['product_model_ids'] ?? []))));
        if ($ids) {
            $out['product_model_ids'] = $ids;
        }
        $batches = array_values(array_unique(array_filter(array_map(fn ($b) => trim((string) $b), (array) ($criteria['batches'] ?? [])))));
        if ($batches) {
            $out['batches'] = $batches;
        }
        foreach (['serial_from', 'serial_to'] as $k) {
            if (! empty($criteria[$k])) {
                $out[$k] = $this->serials->normalize((string) $criteria[$k]);
            }
        }
        foreach (['manufactured_from', 'manufactured_to'] as $k) {
            if (! empty($criteria[$k])) {
                $out[$k] = (string) $criteria[$k];
            }
        }
        if (! $out) {
            throw new DomainException('Definí al menos un criterio (modelo, lote, rango de series o fechas de fabricación).', 422, [
                'errors' => ['criteria' => ['Definí al menos un criterio.']],
            ]);
        }

        return $out;
    }

    /** Warranties reached by a recall (all criteria combine with AND). */
    public function matching(Recall $recall): Builder
    {
        $c = $recall->criteria ?? [];
        $q = Warranty::withoutGlobalScopes()
            ->where('warranties.brand_id', $recall->brand_id)
            ->whereIn('warranties.status', [Warranty::STATUS_ACTIVE, Warranty::STATUS_EXPIRED]);

        if (! empty($c['product_model_ids'])) {
            $q->whereIn('warranties.product_model_id', $c['product_model_ids']);
        }
        if (! empty($c['serial_from'])) {
            $q->where('warranties.serial', '>=', $c['serial_from']);
        }
        if (! empty($c['serial_to'])) {
            $q->where('warranties.serial', '<=', $c['serial_to']);
        }
        if (! empty($c['batches']) || ! empty($c['manufactured_from']) || ! empty($c['manufactured_to'])) {
            $q->whereHas('serialNumber', function ($s) use ($c) {
                $s->withoutGlobalScopes();
                if (! empty($c['batches'])) {
                    $s->whereIn('batch', $c['batches']);
                }
                if (! empty($c['manufactured_from'])) {
                    $s->whereDate('manufactured_at', '>=', $c['manufactured_from']);
                }
                if (! empty($c['manufactured_to'])) {
                    $s->whereDate('manufactured_at', '<=', $c['manufactured_to']);
                }
            });
        }

        return $q;
    }

    /** @return array{warranties:int, buyers:int} */
    public function counts(Recall $recall): array
    {
        $q = $this->matching($recall);

        return [
            'warranties' => (clone $q)->count(),
            'buyers' => (clone $q)->distinct()->count('warranties.buyer_id'),
        ];
    }

    public function create(array $data): Recall
    {
        $data['criteria'] = $this->normalizeCriteria($data['criteria'] ?? []);

        return Recall::create($data + ['status' => 'draft']);
    }

    public function update(Recall $recall, array $data): Recall
    {
        if ($recall->status !== 'draft') {
            throw new DomainException('Un recall publicado no se puede editar. Podés cerrarlo.', 409);
        }
        if (array_key_exists('criteria', $data)) {
            $data['criteria'] = $this->normalizeCriteria($data['criteria'] ?? []);
        }
        $recall->update($data);

        return $recall;
    }

    public function delete(Recall $recall): void
    {
        if ($recall->status !== 'draft') {
            throw new DomainException('Solo se pueden eliminar recalls en borrador.', 409);
        }
        $recall->delete();
    }

    /** Creates the notices and queues the mails in batches. Returns the number of notices. */
    public function publish(Recall $recall): int
    {
        $created = DB::transaction(function () use ($recall) {
            $locked = Recall::withoutGlobalScopes()->lockForUpdate()->findOrFail($recall->id);
            if ($locked->status !== 'draft') {
                throw new DomainException('Este recall ya fue publicado.', 409);
            }
            $locked->update(['status' => 'published', 'published_at' => now()]);

            $now = now();
            $count = 0;
            $this->matching($locked)->select(['warranties.id', 'warranties.buyer_id'])->orderBy('warranties.id')
                ->chunk(500, function ($rows) use ($locked, $now, &$count) {
                    $insert = $rows->map(fn ($w) => [
                        'recall_id' => $locked->id, 'warranty_id' => $w->id, 'buyer_id' => $w->buyer_id,
                        'created_at' => $now, 'updated_at' => $now,
                    ])->all();
                    $count += RecallNotice::insertOrIgnore($insert);
                });

            UsageEvent::record($locked->brand_id, 'RECALL_PUBLISHED', ['recall_id' => $locked->id, 'notices' => $count]);

            return $count;
        });

        $recall->refresh();
        $batch = max(1, (int) config('warrantyloop.recalls.mail_batch_size'));
        RecallNotice::where('recall_id', $recall->id)->whereNull('sent_at')->orderBy('id')->pluck('id')
            ->chunk($batch)->each(fn ($ids) => SendRecallNotices::dispatch($recall->id, $ids->values()->all()));

        return $created;
    }

    /** Sends one batch (called from the queued job). */
    public function sendBatch(int $recallId, array $noticeIds): int
    {
        $recall = Recall::withoutGlobalScopes()->find($recallId);
        if (! $recall || $recall->status === 'draft') {
            return 0;
        }
        $sent = 0;
        $notices = RecallNotice::with(['warranty' => fn ($q) => $q->withoutGlobalScopes()->with(['productModel' => fn ($m) => $m->withoutGlobalScopes()])])
            ->whereIn('id', $noticeIds)->whereNull('sent_at')->get();

        foreach ($notices as $notice) {
            $buyer = Buyer::withoutGlobalScopes()->find($notice->buyer_id);
            if ($buyer) {
                $product = $notice->warranty?->productModel?->name;
                $prefix = $recall->severity === 'safety' ? 'Aviso de seguridad' : 'Aviso importante';
                if ($recall->severity === 'info') {
                    $prefix = 'Aviso';
                }
                $this->notifier->notify(
                    $buyer,
                    'recall',
                    "{$prefix}: {$recall->title}",
                    trim(($product ? "Afecta a tu {$product} (serie {$notice->warranty->serial}).\n\n" : '').$recall->description),
                    "/garantias/{$notice->warranty_id}",
                    ['Qué tenés que hacer: '.$recall->instructions],
                    'Ver el aviso',
                    true,
                    false,
                );
            }
            $notice->update(['sent_at' => now()]);
            $sent++;
        }

        return $sent;
    }

    public function close(Recall $recall): Recall
    {
        if ($recall->status !== 'published') {
            throw new DomainException('Solo se pueden cerrar recalls publicados.', 409);
        }
        $recall->update(['status' => 'closed', 'closed_at' => now()]);

        return $recall;
    }

    /** @return array{total:int, sent:int, seen:int, acknowledged:int, resolved:int} */
    public function stats(Recall $recall): array
    {
        $row = RecallNotice::where('recall_id', $recall->id)->selectRaw(
            'COUNT(*) as total, COUNT(sent_at) as sent, COUNT(seen_at) as seen, COUNT(acknowledged_at) as acknowledged, COUNT(resolved_at) as resolved'
        )->first();

        return [
            'total' => (int) $row->total, 'sent' => (int) $row->sent, 'seen' => (int) $row->seen,
            'acknowledged' => (int) $row->acknowledged, 'resolved' => (int) $row->resolved,
        ];
    }

    public function acknowledge(Buyer $buyer, int $noticeId): RecallNotice
    {
        $notice = RecallNotice::where('id', $noticeId)->where('buyer_id', $buyer->id)->first();
        if (! $notice) {
            throw new DomainException('Aviso no encontrado.', 404);
        }
        $notice->update([
            'seen_at' => $notice->seen_at ?? now(),
            'acknowledged_at' => $notice->acknowledged_at ?? now(),
        ]);

        return $notice;
    }

    public function setResolved(RecallNotice $notice, bool $resolved): RecallNotice
    {
        $notice->update(['resolved_at' => $resolved ? ($notice->resolved_at ?? now()) : null]);

        return $notice;
    }
}
