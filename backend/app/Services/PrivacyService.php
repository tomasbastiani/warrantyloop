<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Buyer;
use App\Models\BuyerInboxMessage;
use App\Models\BuyerLoginCode;
use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\ClaimMessage;
use App\Models\DataRequest;
use App\Models\PointsLedgerEntry;
use App\Models\RecallNotice;
use App\Models\UsageEvent;
use App\Models\Warranty;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Buyer data rights (download / delete) and the marketing export.
 */
class PrivacyService
{
    /** Everything the brand stores about this buyer, and nothing about anyone else. */
    public function export(Buyer $buyer): array
    {
        $warranties = Warranty::withoutGlobalScopes()->where('buyer_id', $buyer->id)
            ->with(['productModel' => fn ($q) => $q->withoutGlobalScopes(), 'extensions'])->orderBy('id')->get();
        $claims = Claim::withoutGlobalScopes()->where('buyer_id', $buyer->id)
            ->with(['problemCategory' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('id')->get();
        $messages = ClaimMessage::whereIn('claim_id', $claims->pluck('id'))
            ->where('visibility', ClaimMessage::PUBLIC)->orderBy('id')->get()->groupBy('claim_id');

        DataRequest::create(['brand_id' => $buyer->brand_id, 'buyer_id' => $buyer->id, 'type' => 'export', 'status' => 'done', 'processed_at' => now()]);

        $brand = Brand::find($buyer->brand_id);

        return [
            'generated_at' => now()->toIso8601String(),
            'brand' => $brand?->name,
            'profile' => [
                'email' => $buyer->email, 'name' => $buyer->name, 'phone' => $buyer->phone,
                'province' => $buyer->province, 'city' => $buyer->city, 'created_at' => $buyer->created_at?->toIso8601String(),
                'last_login_at' => $buyer->last_login_at?->toIso8601String(),
            ],
            'consents' => [
                'privacy_consent_at' => $buyer->privacy_consent_at?->toIso8601String(),
                'marketing_consent' => $buyer->marketing_consent,
                'marketing_consent_at' => $buyer->marketing_consent_at?->toIso8601String(),
            ],
            'warranties' => $warranties->map(fn (Warranty $w) => [
                'product' => $w->productModel?->name, 'sku' => $w->productModel?->sku, 'serial' => $w->serial,
                'status' => $w->status, 'purchase_date' => $w->purchase_date?->toDateString(),
                'warranty_start' => $w->warranty_start?->toDateString(), 'warranty_end' => $w->warranty_end?->toDateString(),
                'retailer_name' => $w->retailer_name, 'retailer_city' => $w->retailer_city,
                'has_receipt' => (bool) $w->receipt_path, 'registered_at' => $w->registered_at?->toIso8601String(),
                'extensions' => $w->extensions->map(fn ($e) => ['months' => $e->months, 'source' => $e->source, 'created_at' => $e->created_at?->toIso8601String()])->all(),
            ])->all(),
            'claims' => $claims->map(fn (Claim $c) => [
                'number' => $c->number, 'status' => $c->status, 'resolution' => $c->resolution,
                'category' => $c->problemCategory?->label, 'description' => $c->description,
                'failure_date' => $c->failure_date?->toDateString(), 'created_at' => $c->created_at?->toIso8601String(),
                // Only public messages: internal staff notes are not part of the buyer's data view.
                'messages' => ($messages[$c->id] ?? collect())->map(fn ($m) => [
                    'from' => $m->author_type === 'buyer' ? 'Vos' : ($brand?->name ?? 'Marca'),
                    'body' => $m->body, 'created_at' => $m->created_at?->toIso8601String(),
                ])->values()->all(),
            ])->all(),
            'inbox' => BuyerInboxMessage::where('buyer_id', $buyer->id)->orderBy('id')->get()
                ->map(fn ($m) => ['type' => $m->type, 'title' => $m->title, 'body' => $m->body, 'created_at' => $m->created_at?->toIso8601String(), 'read_at' => $m->read_at?->toIso8601String()])->all(),
            'recall_notices' => RecallNotice::where('buyer_id', $buyer->id)->with(['recall' => fn ($q) => $q->withoutGlobalScopes()])->get()
                ->map(fn ($n) => ['recall' => $n->recall?->title, 'sent_at' => $n->sent_at?->toIso8601String(), 'acknowledged_at' => $n->acknowledged_at?->toIso8601String()])->all(),
            'points' => PointsLedgerEntry::where('buyer_id', $buyer->id)->orderBy('id')->get()
                ->map(fn ($p) => ['delta' => $p->delta, 'reason' => $p->reason, 'created_at' => $p->created_at?->toIso8601String(), 'expires_at' => $p->expires_at?->toIso8601String()])->all(),
        ];
    }

    /**
     * Anonymizes the buyer (name, e-mail, phone, city) and deletes receipts and
     * claim photos. Warranties and claims stay, anonymous, for brand statistics.
     */
    public function delete(Buyer $buyer): void
    {
        $paths = [];

        DB::transaction(function () use ($buyer, &$paths) {
            $warranties = Warranty::withoutGlobalScopes()->where('buyer_id', $buyer->id)->get();
            foreach ($warranties as $w) {
                if ($w->receipt_path) {
                    $paths[] = $w->receipt_path;
                }
                $w->receipt_path = null;
                $w->receipt_sha256 = null;
                $w->retailer_city = null;
                $w->save();
            }

            $claimIds = Claim::withoutGlobalScopes()->where('buyer_id', $buyer->id)->pluck('id');
            $attachments = ClaimAttachment::whereIn('claim_id', $claimIds)->get();
            foreach ($attachments as $a) {
                $paths[] = $a->path;
            }
            ClaimAttachment::whereIn('claim_id', $claimIds)->delete();

            BuyerInboxMessage::where('buyer_id', $buyer->id)->delete();
            BuyerLoginCode::withoutGlobalScopes()->where('brand_id', $buyer->brand_id)->where('email', $buyer->email)->delete();
            $buyer->tokens()->delete();

            $buyer->forceFill([
                'email' => "eliminado-{$buyer->id}@anonimo.invalid",
                'name' => 'Comprador eliminado',
                'phone' => null,
                'city' => null,
                'marketing_consent' => false,
                'marketing_consent_at' => null,
                'deleted_requested_at' => now(),
            ])->save();

            DataRequest::create(['brand_id' => $buyer->brand_id, 'buyer_id' => $buyer->id, 'type' => 'delete', 'status' => 'done', 'processed_at' => now()]);
        });

        $disk = Storage::disk('private');
        foreach (array_unique(array_filter($paths)) as $path) {
            $disk->delete($path);
        }
    }

    /**
     * CSV rows of buyers who accepted marketing (and only them). The export is
     * recorded as a usage event, without personal data.
     *
     * @return iterable<array>
     */
    public function marketingExportRows(int $brandId, int $staffId): iterable
    {
        $query = Buyer::withoutGlobalScopes()->where('brand_id', $brandId)
            ->where('marketing_consent', true)->whereNull('deleted_requested_at')->orderBy('id');

        UsageEvent::record($brandId, 'BUYERS_EXPORTED', ['staff_id' => $staffId, 'rows' => (clone $query)->count()]);

        yield ['nombre', 'email', 'telefono', 'provincia', 'ciudad', 'consentimiento_marketing', 'garantias'];
        foreach ($query->withCount(['warranties' => fn ($q) => $q->withoutGlobalScopes()])->cursor() as $b) {
            yield [$b->name, $b->email, $b->phone, $b->province, $b->city, $b->marketing_consent_at?->format('d/m/Y'), $b->warranties_count];
        }
    }
}
