<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Buyer;
use App\Models\ProductModel;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\UsageEvent;
use App\Models\Warranty;
use Illuminate\Support\Facades\DB;

/**
 * Redeems points for a warranty extension. The buyer row is locked for the
 * whole transaction, so two concurrent redemptions cannot spend the same
 * points twice.
 */
class RedemptionService
{
    public function __construct(private PointsLedger $ledger, private WarrantyRegistrar $registrar)
    {
    }

    public function redeem(Buyer $buyer, int $rewardId, int $warrantyId): Redemption
    {
        return DB::transaction(function () use ($buyer, $rewardId, $warrantyId) {
            $locked = Buyer::withoutGlobalScopes()->whereKey($buyer->id)->lockForUpdate()->firstOrFail();

            $reward = Reward::withoutGlobalScopes()->where('brand_id', $locked->brand_id)->where('is_active', true)->find($rewardId);
            if (! $reward) {
                throw new DomainException('La recompensa no está disponible.', 422, ['errors' => ['reward_id' => ['Recompensa no disponible.']]]);
            }
            $warranty = Warranty::withoutGlobalScopes()->where('buyer_id', $locked->id)->find($warrantyId);
            if (! $warranty) {
                throw new DomainException('Garantía no encontrada.', 404);
            }
            if ($warranty->status !== Warranty::STATUS_ACTIVE) {
                throw new DomainException('Solo podés extender garantías vigentes.', 422, ['errors' => ['warranty_id' => ['La garantía no está vigente.']]]);
            }
            $category = ProductModel::withoutGlobalScopes()->whereKey($warranty->product_model_id)->value('category');
            if (! PointsLedger::applies($reward, $category)) {
                throw new DomainException('Esta recompensa no aplica a ese producto.', 422, ['errors' => ['reward_id' => ['No aplica a este producto.']]]);
            }

            $balance = $this->ledger->balance($locked);
            if ($balance < $reward->points_cost) {
                throw new DomainException("No te alcanzan los puntos: tenés {$balance} y necesitás {$reward->points_cost}.", 422, [
                    'errors' => ['reward_id' => ['Saldo insuficiente.']], 'balance' => $balance,
                ]);
            }

            $redemption = Redemption::create([
                'buyer_id' => $locked->id, 'reward_id' => $reward->id, 'warranty_id' => $warranty->id, 'points' => $reward->points_cost,
            ]);
            $this->ledger->debit($locked, $reward->points_cost, 'redemption', 'redemption', $redemption->id);

            $this->registrar->addExtension($warranty, $reward->months, 'points', null, "Canje de puntos #{$redemption->id}", $reward->name);
            $extensionId = $warranty->extensions()->latest('id')->value('id');
            $redemption->update(['warranty_extension_id' => $extensionId]);

            UsageEvent::record($locked->brand_id, 'POINTS_REDEEMED', [
                'redemption_id' => $redemption->id, 'reward_id' => $reward->id, 'points' => $reward->points_cost, 'warranty_id' => $warranty->id,
            ]);

            return $redemption->fresh();
        });
    }
}
