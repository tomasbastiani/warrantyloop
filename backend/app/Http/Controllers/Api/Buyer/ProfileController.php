<?php

namespace App\Http\Controllers\Api\Buyer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\UpdateProfileRequest;
use App\Http\Resources\BuyerResource;
use App\Services\PrivacyService;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): BuyerResource
    {
        return new BuyerResource($request->user());
    }

    public function update(UpdateProfileRequest $request): BuyerResource
    {
        $buyer = $request->user();
        $data = $request->validated();
        if (array_key_exists('marketing_consent', $data) && (bool) $data['marketing_consent'] !== $buyer->marketing_consent) {
            $data['marketing_consent_at'] = $data['marketing_consent'] ? now() : null;
        }
        $buyer->update($data);

        return new BuyerResource($buyer->fresh());
    }

    /** Download of the buyer's own data (JSON). */
    public function export(Request $request, PrivacyService $privacy)
    {
        $data = $privacy->export($request->user());

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="mis-datos.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /** Deletes the account: anonymizes personal data and removes files. */
    public function destroy(Request $request, PrivacyService $privacy)
    {
        $request->validate(['confirm' => 'required|in:ELIMINAR'], ['confirm.in' => 'Escribí ELIMINAR para confirmar.']);
        $privacy->delete($request->user());

        return response()->noContent();
    }
}
