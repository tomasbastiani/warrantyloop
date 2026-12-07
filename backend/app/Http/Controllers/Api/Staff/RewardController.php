<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\Redemption;
use App\Models\Reward;
use Illuminate\Http\Request;

class RewardController extends Controller
{
    public function index()
    {
        $rewards = Reward::orderBy('points_cost')->get();
        $counts = Redemption::whereIn('reward_id', $rewards->pluck('id'))->selectRaw('reward_id, COUNT(*) as n')->groupBy('reward_id')->pluck('n', 'reward_id');

        return ['data' => $rewards->map(fn (Reward $r) => $r->toArray() + ['redemptions_count' => (int) ($counts[$r->id] ?? 0)])];
    }

    public function store(Request $request)
    {
        return response()->json(['data' => Reward::create($this->validated($request) + ['type' => 'warranty_extension'])], 201);
    }

    public function update(Request $request, Reward $reward)
    {
        $reward->update($this->validated($request, true));

        return ['data' => $reward];
    }

    /** Rewards already redeemed are deactivated instead of deleted. */
    public function destroy(Reward $reward)
    {
        if (Redemption::where('reward_id', $reward->id)->exists()) {
            $reward->update(['is_active' => false]);

            return ['data' => $reward, 'deactivated' => true];
        }
        $reward->delete();

        return response()->noContent();
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'name' => "{$req}|string|max:120",
            'months' => "{$req}|integer|min:1|max:60",
            'points_cost' => "{$req}|integer|min:1|max:1000000",
            'applicable_categories' => 'nullable|array',
            'applicable_categories.*' => 'string|max:80',
            'is_active' => 'sometimes|boolean',
        ], [], ['name' => 'nombre', 'months' => 'meses', 'points_cost' => 'puntos']);
        if (array_key_exists('applicable_categories', $data)) {
            $data['applicable_categories'] = array_values(array_filter($data['applicable_categories'] ?? [])) ?: null;
        }

        return $data;
    }
}
