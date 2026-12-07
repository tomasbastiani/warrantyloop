<?php

namespace App\Http\Controllers\Api\Staff;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StaffUserRequest;
use App\Models\StaffUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(StaffUser::with('serviceCenter:id,name')->orderBy('name')->get());
    }

    public function store(StaffUserRequest $request): JsonResponse
    {
        $user = StaffUser::create($request->validated() + ['is_active' => true]);

        return response()->json($user->load('serviceCenter:id,name'), 201);
    }

    public function show(StaffUser $staffUser): JsonResponse
    {
        return response()->json($staffUser->load('serviceCenter:id,name'));
    }

    public function update(StaffUserRequest $request, StaffUser $staffUser): JsonResponse
    {
        $data = $request->validated();
        if (empty($data['password'])) {
            unset($data['password']);
        }
        if ($staffUser->id === $request->user()->id && (($data['role'] ?? 'owner') !== 'owner' || ($data['is_active'] ?? true) === false)) {
            throw new DomainException('No podés quitarte el rol de owner ni desactivarte.');
        }
        $staffUser->update($data);

        return response()->json($staffUser->load('serviceCenter:id,name'));
    }

    public function destroy(Request $request, StaffUser $staffUser): JsonResponse
    {
        if ($staffUser->id === $request->user()->id) {
            throw new DomainException('No podés eliminar tu propio usuario.');
        }
        // Users keep history (assignments, reviews): they are deactivated, not deleted.
        $staffUser->update(['is_active' => false]);
        $staffUser->tokens()->delete();

        return response()->json(['message' => 'Usuario desactivado.']);
    }
}
