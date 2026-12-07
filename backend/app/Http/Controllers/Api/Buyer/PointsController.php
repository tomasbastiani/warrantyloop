<?php

namespace App\Http\Controllers\Api\Buyer;

use App\Http\Controllers\Controller;
use App\Models\PointsLedgerEntry;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\Warranty;
use App\Services\PointsLedger;
use App\Services\RedemptionService;
use Illuminate\Http\Request;

class PointsController extends Controller
{
    private const REASONS = ['registration' => 'Registro de producto', 'redemption' => 'Canje', 'expiry' => 'Vencimiento', 'adjustment' => 'Ajuste'];

    public function __construct(private PointsLedger $ledger)
    {
    }

    /** Balance, movements and upcoming expirations. */
    public function points(Request $request)
    {
        $buyer = $request->user();
        $balance = $this->ledger->balance($buyer);
        $entries = PointsLedgerEntry::where('buyer_id', $buyer->id)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();

        return [
            'balance' => $balance,
            'expirations' => $this->ledger->upcomingExpirations($buyer),
            'movements' => $entries->map(fn ($e) => [
                'id' => $e->id, 'delta' => $e->delta, 'reason' => $e->reason, 'label' => self::REASONS[$e->reason] ?? $e->reason,
                'created_at' => $e->created_at?->toIso8601String(), 'expires_at' => $e->expires_at?->toDateString(),
            ]),
            'redemptions' => Redemption::where('buyer_id', $buyer->id)->with(['reward', 'warranty.productModel'])->orderByDesc('id')->get()->map(fn ($r) => [
                'id' => $r->id, 'points' => $r->points, 'reward' => $r->reward?->name, 'product' => $r->warranty?->productModel?->name,
                'warranty_id' => $r->warranty_id, 'created_at' => $r->created_at?->toIso8601String(),
            ]),
        ];
    }

    /** Active rewards and, for each, the buyer's warranties it applies to. */
    public function rewards(Request $request)
    {
        $warranties = Warranty::where('buyer_id', $request->user()->id)->where('status', Warranty::STATUS_ACTIVE)->with('productModel')->get();

        return ['data' => Reward::where('is_active', true)->orderBy('points_cost')->get()->map(fn (Reward $r) => [
            'id' => $r->id, 'name' => $r->name, 'months' => $r->months, 'points_cost' => $r->points_cost,
            'warranties' => $warranties->filter(fn ($w) => PointsLedger::applies($r, $w->productModel?->category))->map(fn ($w) => [
                'id' => $w->id, 'product' => $w->productModel?->name, 'serial' => $w->serial, 'warranty_end' => $w->warranty_end?->toDateString(),
            ])->values(),
        ])];
    }

    public function redeem(Request $request, RedemptionService $redemptions)
    {
        $data = $request->validate(['reward_id' => 'required|integer', 'warranty_id' => 'required|integer'], [], ['reward_id' => 'recompensa', 'warranty_id' => 'garantía']);
        $redemption = $redemptions->redeem($request->user(), (int) $data['reward_id'], (int) $data['warranty_id']);
        $warranty = Warranty::find($redemption->warranty_id);

        return response()->json(['data' => [
            'id' => $redemption->id, 'points' => $redemption->points, 'warranty_id' => $warranty->id,
            'warranty_end' => $warranty->warranty_end->toDateString(), 'balance' => $this->ledger->balance($request->user()),
        ]], 201);
    }
}
