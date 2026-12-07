<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ServiceCenterRequest;
use App\Models\ServiceCenter;
use Illuminate\Http\JsonResponse;

class ServiceCenterController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(ServiceCenter::withCount('technicians')->orderBy('name')->get());
    }

    public function store(ServiceCenterRequest $request): JsonResponse
    {
        return response()->json(ServiceCenter::create($request->validated()), 201);
    }

    public function show(ServiceCenter $serviceCenter): JsonResponse
    {
        return response()->json($serviceCenter);
    }

    public function update(ServiceCenterRequest $request, ServiceCenter $serviceCenter): JsonResponse
    {
        $serviceCenter->update($request->validated());

        return response()->json($serviceCenter);
    }

    public function destroy(ServiceCenter $serviceCenter): JsonResponse
    {
        $serviceCenter->update(['is_active' => false]);

        return response()->json(['message' => 'Service técnico desactivado.']);
    }
}
