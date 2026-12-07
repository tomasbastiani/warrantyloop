<?php

namespace App\Http\Controllers\Api\Buyer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\UpdateProfileRequest;
use App\Http\Resources\BuyerResource;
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
}
