<?php

namespace App\Services;

use App\Models\Buyer;
use App\Models\Warranty;

/**
 * Extension points between modules (kept explicit and synchronous).
 */
class Hooks
{
    public function __construct(private PointsLedger $points)
    {
    }

    public function warrantyActivated(Warranty $warranty): void
    {
        $this->points->creditRegistration($warranty);
    }

    /** @return string[] extra mail paragraphs for an expiry reminder */
    public function expiryReminderExtras(Warranty $warranty): array
    {
        $buyer = Buyer::withoutGlobalScopes()->find($warranty->buyer_id);
        if (! $buyer) {
            return [];
        }
        $balance = $this->points->balance($buyer);
        $reward = $this->points->rewardsFor($warranty)->first(fn ($r) => $r->points_cost <= $balance);
        if (! $reward) {
            return [];
        }

        return ["Tenés {$balance} puntos: podés extender esta garantía {$reward->months} meses canjeando {$reward->points_cost} puntos desde la app (Mis puntos)."];
    }
}
