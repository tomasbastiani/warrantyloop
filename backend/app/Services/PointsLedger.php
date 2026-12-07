<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Buyer;
use App\Models\PointsLedgerEntry;
use App\Models\ProductModel;
use App\Models\Reward;
use App\Models\UsageEvent;
use App\Models\Warranty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Immutable points ledger. The balance is always the sum of the entries.
 *
 * Expiration: debits (redemptions, negative adjustments) consume credits in
 * order of expiration (FIFO). When a credit expires with an unconsumed
 * remainder, an "expiry" entry with that negative amount is written, once,
 * referencing the credit.
 */
class PointsLedger
{
    public function __construct(private BuyerNotifier $notifier)
    {
    }

    private function entries(Buyer $buyer): Collection
    {
        return PointsLedgerEntry::withoutGlobalScopes()->where('buyer_id', $buyer->id)->orderBy('id')->get();
    }

    public function balance(Buyer $buyer, ?Carbon $now = null): int
    {
        $this->expire($buyer, $now);

        return (int) PointsLedgerEntry::withoutGlobalScopes()->where('buyer_id', $buyer->id)->sum('delta');
    }

    /** Credits for an activated warranty (once per warranty). */
    public function creditRegistration(Warranty $warranty): ?PointsLedgerEntry
    {
        $brand = Brand::find($warranty->brand_id);
        $points = (int) ($brand?->points_per_registration ?? 0);
        if ($points <= 0) {
            return null;
        }
        $exists = PointsLedgerEntry::withoutGlobalScopes()->where('reason', 'registration')
            ->where('reference_type', 'warranty')->where('reference_id', $warranty->id)->exists();
        if ($exists) {
            return null;
        }
        $buyer = Buyer::withoutGlobalScopes()->find($warranty->buyer_id);
        if (! $buyer || $buyer->isAnonymized()) {
            return null;
        }

        $months = (int) $brand->points_expiry_months;
        $entry = PointsLedgerEntry::create([
            'brand_id' => $brand->id, 'buyer_id' => $buyer->id, 'delta' => $points, 'reason' => 'registration',
            'reference_type' => 'warranty', 'reference_id' => $warranty->id,
            'expires_at' => $months > 0 ? now()->addMonthsNoOverflow($months)->endOfDay() : null,
        ]);
        UsageEvent::record($brand->id, 'POINTS_EARNED', ['warranty_id' => $warranty->id, 'points' => $points]);

        $model = ProductModel::withoutGlobalScopes()->find($warranty->product_model_id);
        $expiry = $entry->expires_at ? ' Vencen el '.$entry->expires_at->format('d/m/Y').'.' : '';
        $this->notifier->notify($buyer, 'points', "Sumaste {$points} puntos",
            "Por registrar tu {$model?->name}.{$expiry} Podés usarlos para extender tu garantía.", '/puntos', [], 'Ver mis puntos', false);

        return $entry;
    }

    public function debit(Buyer $buyer, int $points, string $reason, string $refType, int $refId): PointsLedgerEntry
    {
        return PointsLedgerEntry::create([
            'brand_id' => $buyer->brand_id, 'buyer_id' => $buyer->id, 'delta' => -abs($points), 'reason' => $reason,
            'reference_type' => $refType, 'reference_id' => $refId,
        ]);
    }

    /** Writes expiry entries for expired, unconsumed credits. Returns points expired. */
    public function expire(Buyer $buyer, ?Carbon $now = null): int
    {
        $now ??= now();
        $entries = $this->entries($buyer);
        $credits = $entries->where('delta', '>', 0)->sortBy(fn ($e) => [$e->expires_at ? 0 : 1, $e->expires_at?->timestamp ?? 0, $e->id])->values();
        $expiries = $entries->where('reason', 'expiry')->keyBy('reference_id');
        $pool = (int) abs($entries->where('delta', '<', 0)->where('reason', '!=', 'expiry')->sum('delta'));

        $expired = 0;
        foreach ($credits as $credit) {
            if ($expiries->has($credit->id)) {
                $pool -= max(0, $credit->delta - abs($expiries[$credit->id]->delta));

                continue;
            }
            $used = min(max($pool, 0), $credit->delta);
            $pool -= $used;
            $remaining = $credit->delta - $used;
            if ($remaining > 0 && $credit->expires_at && $credit->expires_at->lte($now)) {
                PointsLedgerEntry::create([
                    'brand_id' => $credit->brand_id, 'buyer_id' => $buyer->id, 'delta' => -$remaining, 'reason' => 'expiry',
                    'reference_type' => 'points_ledger', 'reference_id' => $credit->id,
                ]);
                $expired += $remaining;
            }
        }

        return $expired;
    }

    /** Remaining (unconsumed) amount per credit that will expire, for "vencimientos". */
    public function upcomingExpirations(Buyer $buyer): array
    {
        $entries = $this->entries($buyer);
        $credits = $entries->where('delta', '>', 0)->sortBy(fn ($e) => [$e->expires_at ? 0 : 1, $e->expires_at?->timestamp ?? 0, $e->id])->values();
        $expiries = $entries->where('reason', 'expiry')->keyBy('reference_id');
        $pool = (int) abs($entries->where('delta', '<', 0)->where('reason', '!=', 'expiry')->sum('delta'));
        $out = [];
        foreach ($credits as $credit) {
            if ($expiries->has($credit->id)) {
                $pool -= max(0, $credit->delta - abs($expiries[$credit->id]->delta));

                continue;
            }
            $used = min(max($pool, 0), $credit->delta);
            $pool -= $used;
            if ($credit->delta - $used > 0 && $credit->expires_at) {
                $out[] = ['points' => $credit->delta - $used, 'expires_at' => $credit->expires_at->toDateString()];
            }
        }

        return $out;
    }

    /** Runs expiration for every buyer that has an expired credit (daily job). */
    public function expireAll(?Carbon $now = null): int
    {
        $now ??= now();
        $total = 0;
        $buyerIds = PointsLedgerEntry::withoutGlobalScopes()->where('delta', '>', 0)->where('expires_at', '<=', $now)->distinct()->pluck('buyer_id');
        foreach (Buyer::withoutGlobalScopes()->whereIn('id', $buyerIds)->get() as $buyer) {
            $total += $this->expire($buyer, $now);
        }

        return $total;
    }

    /** Rewards a warranty could use (active, matching category). */
    public function rewardsFor(Warranty $warranty): Collection
    {
        $category = ProductModel::withoutGlobalScopes()->whereKey($warranty->product_model_id)->value('category');

        return Reward::withoutGlobalScopes()->where('brand_id', $warranty->brand_id)->where('is_active', true)->orderBy('points_cost')->get()
            ->filter(fn (Reward $r) => self::applies($r, $category))->values();
    }

    public static function applies(Reward $reward, ?string $category): bool
    {
        $cats = $reward->applicable_categories;

        return empty($cats) || ($category !== null && in_array($category, $cats, true));
    }
}
