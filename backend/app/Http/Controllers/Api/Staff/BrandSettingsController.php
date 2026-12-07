<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\UpdateBrandRequest;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BrandSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(Brand::findOrFail($request->user()->brand_id));
    }

    public function update(UpdateBrandRequest $request): JsonResponse
    {
        $brand = Brand::findOrFail($request->user()->brand_id);
        $data = $request->safe()->except('logo', 'expiry_days');

        if ($request->has('expiry_days')) {
            $days = collect($request->input('expiry_days'))->map(fn ($d) => (int) $d)->filter(fn ($d) => $d > 0)->unique()->sortDesc()->values()->all();
            $data['alert_settings'] = array_merge($brand->alert_settings ?? [], ['expiry_days' => $days]);
        }

        if ($request->hasFile('logo')) {
            if ($brand->logo_path) {
                Storage::disk('public')->delete($brand->logo_path);
            }
            $data['logo_path'] = $request->file('logo')->store("brands/{$brand->id}", 'public');
        }

        $brand->update($data);

        return response()->json($brand->fresh());
    }
}
