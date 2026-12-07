<?php

namespace App\Http\Controllers\Api\Buyer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\RequestCodeRequest;
use App\Http\Requests\Buyer\VerifyCodeRequest;
use App\Http\Resources\BuyerResource;
use App\Models\Brand;
use App\Services\BuyerOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private BuyerOtpService $otp)
    {
    }

    public function requestCode(RequestCodeRequest $request): JsonResponse
    {
        $brand = Brand::where('slug', $request->input('brand_slug'))->firstOrFail();

        return response()->json(array_merge(
            ['message' => 'Te enviamos un código a tu mail.'],
            $this->otp->requestCode($brand, $request->input('email'), $request->ip()),
        ));
    }

    public function verify(VerifyCodeRequest $request): JsonResponse
    {
        $brand = Brand::where('slug', $request->input('brand_slug'))->firstOrFail();
        $result = $this->otp->verify($brand, $request->input('email'), $request->input('code'), $request->only(
            'name', 'privacy_consent', 'marketing_consent', 'province', 'city', 'phone'
        ));

        return response()->json([
            'token' => $result['token'],
            'is_new' => $result['is_new'],
            'buyer' => new BuyerResource($result['buyer']),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }
}
