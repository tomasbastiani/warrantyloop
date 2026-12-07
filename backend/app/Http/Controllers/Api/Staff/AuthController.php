<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\LoginRequest;
use App\Http\Requests\Staff\RegisterBrandRequest;
use App\Models\StaffUser;
use App\Services\BrandProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterBrandRequest $request, BrandProvisioner $provisioner): JsonResponse
    {
        $result = $provisioner->create(
            ['name' => $request->input('brand_name'), 'support_email' => $request->input('support_email')],
            $request->only('name', 'email', 'password'),
        );

        return response()->json($this->session($result['owner']), 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = StaffUser::withoutGlobalScopes()->where('email', mb_strtolower($request->input('email')))->first();
        if (! $user || ! Hash::check($request->input('password'), $user->password) || ! $user->is_active) {
            return response()->json(['message' => 'Mail o contraseña incorrectos.', 'errors' => ['email' => ['Mail o contraseña incorrectos.']]], 422);
        }

        return response()->json($this->session($user));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('brand', 'serviceCenter');

        return response()->json(['user' => $this->userPayload($user), 'brand' => $user->brand]);
    }

    private function session(StaffUser $user): array
    {
        $user->load('brand', 'serviceCenter');

        return [
            'token' => $user->createToken('staff')->plainTextToken,
            'user' => $this->userPayload($user),
            'brand' => $user->brand,
        ];
    }

    private function userPayload(StaffUser $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'service_center_id' => $user->service_center_id,
            'service_center' => $user->serviceCenter?->only('id', 'name'),
        ];
    }
}
