<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\ProductModel;
use App\Models\SerialNumber;
use Illuminate\Http\JsonResponse;

class BrandController extends Controller
{
    public function show(string $slug): JsonResponse
    {
        $brand = Brand::where('slug', $slug)->firstOrFail();

        return response()->json($brand->publicPayload());
    }

    public function models(string $slug): JsonResponse
    {
        $brand = Brand::where('slug', $slug)->firstOrFail();
        $models = ProductModel::withoutGlobalScopes()->where('brand_id', $brand->id)
            ->where('is_active', true)->where('is_registrable', true)->orderBy('name')->get();

        return response()->json($models->map->publicPayload()->values());
    }

    public function modelByToken(string $token): JsonResponse
    {
        $model = ProductModel::withoutGlobalScopes()->where('public_token', $token)->where('is_active', true)->firstOrFail();
        $brand = Brand::findOrFail($model->brand_id);

        return response()->json(['brand' => $brand->publicPayload(), 'model' => $model->publicPayload(), 'serial' => null]);
    }

    public function unitByToken(string $token): JsonResponse
    {
        $unit = SerialNumber::withoutGlobalScopes()->where('unit_token', $token)->firstOrFail();
        $model = ProductModel::withoutGlobalScopes()->where('is_active', true)->findOrFail($unit->product_model_id);
        $brand = Brand::findOrFail($model->brand_id);

        return response()->json(['brand' => $brand->publicPayload(), 'model' => $model->publicPayload(), 'serial' => $unit->serial]);
    }
}
