<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\ProblemCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProblemCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(ProblemCategory::orderBy('sort_order')->orderBy('label')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['label' => 'required|string|max:120', 'sort_order' => 'nullable|integer|min:0|max:1000', 'is_active' => 'sometimes|boolean']);

        return response()->json(ProblemCategory::create($data + ['sort_order' => 0]), 201);
    }

    public function show(ProblemCategory $problemCategory): JsonResponse
    {
        return response()->json($problemCategory);
    }

    public function update(Request $request, ProblemCategory $problemCategory): JsonResponse
    {
        $problemCategory->update($request->validate(['label' => 'sometimes|required|string|max:120', 'sort_order' => 'nullable|integer|min:0|max:1000', 'is_active' => 'sometimes|boolean']));

        return response()->json($problemCategory);
    }

    public function destroy(ProblemCategory $problemCategory): JsonResponse
    {
        $problemCategory->update(['is_active' => false]);

        return response()->json(['message' => 'Categoría desactivada.']);
    }
}
