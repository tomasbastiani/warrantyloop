<?php

namespace App\Services;

use App\Models\Warranty;
use Illuminate\Support\Carbon;
use Illuminate\Support\CarbonInterface;

/**
 * Deterministic warranty dates:
 *   start = purchase_date
 *   end   = purchase_date + (model months + extension months) − 1 day
 * When the target day does not exist in the target month, the last day of
 * that month is used (before subtracting the day).
 */
class WarrantyDateCalculator
{
    public function end(CarbonInterface|string $purchaseDate, int $totalMonths): Carbon
    {
        $start = Carbon::parse($purchaseDate)->startOfDay();

        return $start->copy()->addMonthsNoOverflow($totalMonths)->subDay();
    }

    public function totalMonths(Warranty $warranty): int
    {
        $base = (int) $warranty->productModel()->withoutGlobalScopes()->value('warranty_months');

        return $base + (int) $warranty->extensions()->sum('months');
    }

    /** Recomputes start/end from the purchase date, model months and extensions. */
    public function apply(Warranty $warranty): Warranty
    {
        $warranty->warranty_start = $warranty->purchase_date;
        $warranty->warranty_end = $this->end($warranty->purchase_date, $this->totalMonths($warranty));

        return $warranty;
    }
}
