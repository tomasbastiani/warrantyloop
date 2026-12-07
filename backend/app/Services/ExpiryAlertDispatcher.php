<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Buyer;
use App\Models\ProductModel;
use App\Models\SentAlert;
use App\Models\UsageEvent;
use App\Models\Warranty;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

/**
 * Daily job:
 *  1. expires active warranties whose warranty_end is before today;
 *  2. sends expiry reminders when (warranty_end − today) reaches one of the
 *     brand's configured offsets (alert_settings.expiry_days).
 *
 * If the job did not run on the exact day, the nearest pending reminder is
 * sent late, once (sent_alerts is unique per warranty/type/offset).
 */
class ExpiryAlertDispatcher
{
    public const TYPE = 'expiry';

    public function __construct(private BuyerNotifier $notifier, private Hooks $hooks)
    {
    }

    /** @return array{expired:int, alerts:int} */
    public function run(?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::now())->copy()->startOfDay();

        $expired = $this->expire($today);
        $alerts = 0;

        foreach (Brand::query()->get() as $brand) {
            $alerts += $this->dispatchForBrand($brand, $today);
        }

        return ['expired' => $expired, 'alerts' => $alerts];
    }

    public function expire(Carbon $today): int
    {
        return Warranty::withoutGlobalScopes()
            ->where('status', Warranty::STATUS_ACTIVE)
            ->whereDate('warranty_end', '<', $today->toDateString())
            ->update(['status' => Warranty::STATUS_EXPIRED, 'serial_lock' => null, 'updated_at' => now()]);
    }

    private function dispatchForBrand(Brand $brand, Carbon $today): int
    {
        $offsets = $brand->expiryAlertDays();
        if (! $offsets) {
            return 0;
        }
        $max = max($offsets);
        $sent = 0;

        Warranty::withoutGlobalScopes()
            ->where('brand_id', $brand->id)
            ->where('status', Warranty::STATUS_ACTIVE)
            ->whereDate('warranty_end', '>=', $today->toDateString())
            ->whereDate('warranty_end', '<=', $today->copy()->addDays($max)->toDateString())
            ->orderBy('id')
            ->chunkById(200, function ($warranties) use ($brand, $offsets, $today, &$sent) {
                foreach ($warranties as $warranty) {
                    if ($this->dispatchOne($brand, $warranty, $offsets, $today)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    /** @param  int[]  $offsets */
    public function dispatchOne(Brand $brand, Warranty $warranty, array $offsets, Carbon $today): bool
    {
        $daysLeft = (int) $today->diffInDays($warranty->warranty_end->copy()->startOfDay(), false);

        // Offsets whose moment has arrived; the nearest one is the one that matters.
        $due = array_values(array_filter($offsets, fn ($o) => $o >= $daysLeft));
        if (! $due) {
            return false;
        }
        $offset = min($due);

        $already = SentAlert::where('warranty_id', $warranty->id)->where('type', self::TYPE)->where('offset_days', '<=', $offset)->exists();
        if ($already) {
            return false;
        }

        try {
            SentAlert::create(['warranty_id' => $warranty->id, 'type' => self::TYPE, 'offset_days' => $offset, 'sent_at' => now()]);
        } catch (QueryException $e) {
            return false; // another run sent it concurrently
        }

        $buyer = Buyer::withoutGlobalScopes()->find($warranty->buyer_id);
        $model = ProductModel::withoutGlobalScopes()->find($warranty->product_model_id);
        if (! $buyer || ! $model) {
            return false;
        }

        $end = $warranty->warranty_end->format('d/m/Y');
        $title = "Tu garantía del {$model->name} vence el {$end}";
        $body = $daysLeft === 0
            ? 'Hoy es el último día de tu garantía.'
            : ($daysLeft === 1 ? 'Queda 1 día de garantía.' : "Quedan {$daysLeft} días de garantía.").' Si tenés algún problema con el producto, iniciá el reclamo antes del vencimiento.';

        $extra = [];
        if ($brand->warranty_terms_text) {
            $extra[] = 'Condiciones: '.$brand->warranty_terms_text;
        }
        if ($brand->extension_offer_text) {
            $extra[] = $brand->extension_offer_text.($brand->extension_offer_url ? ' '.$brand->extension_offer_url : '');
        }
        foreach ($this->hooks->expiryReminderExtras($warranty) as $line) {
            $extra[] = $line;
        }

        $inboxBody = $body.($brand->extension_offer_text ? "\n\n".$brand->extension_offer_text : '');
        $this->notifier->notify($buyer, 'expiry_reminder', $title, $inboxBody, "/garantias/{$warranty->id}", $extra, 'Ver mi garantía');

        UsageEvent::record($brand->id, 'EXPIRY_ALERT_SENT', [
            'warranty_id' => $warranty->id, 'offset_days' => $offset, 'days_left' => $daysLeft, 'late' => $offset !== $daysLeft,
        ]);

        return true;
    }
}
