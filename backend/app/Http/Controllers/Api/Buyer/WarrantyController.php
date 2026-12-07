<?php

namespace App\Http\Controllers\Api\Buyer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Buyer\RegisterWarrantyRequest;
use App\Http\Resources\WarrantyResource;
use App\Models\RecallNotice;
use App\Models\Warranty;
use App\Services\WarrantyRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class WarrantyController extends Controller
{
    public function index(Request $request)
    {
        $warranties = $request->user()->warranties()
            ->with(['productModel', 'recallNotices.recall'])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'pending_review' THEN 1 WHEN 'expired' THEN 2 ELSE 3 END")
            ->orderBy('warranty_end')
            ->get();

        return WarrantyResource::collection($warranties);
    }

    public function store(RegisterWarrantyRequest $request, WarrantyRegistrar $registrar): JsonResponse
    {
        $warranty = $registrar->register(
            $request->user(),
            $request->safe()->only('product_model_id', 'serial', 'purchase_date', 'retailer_name', 'retailer_city'),
            $request->file('receipt'),
            $request->input('source', 'web'),
        );

        return (new WarrantyResource($warranty->load('productModel', 'extensions')))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): WarrantyResource
    {
        $warranty = $this->own($request, $id)->load(['productModel', 'extensions', 'claims', 'recallNotices.recall']);

        // Opening the detail counts as "seen" for recall notices.
        RecallNotice::whereIn('id', $warranty->recallNotices->pluck('id'))->whereNull('seen_at')->update(['seen_at' => now()]);

        return new WarrantyResource($warranty);
    }

    public function receipt(Request $request, int $id)
    {
        $warranty = $this->own($request, $id);
        abort_unless($warranty->receipt_path && Storage::disk('private')->exists($warranty->receipt_path), 404);

        return Storage::disk('private')->response($warranty->receipt_path, 'ticket', ['Cache-Control' => 'private, no-store']);
    }

    private function own(Request $request, int $id): Warranty
    {
        $warranty = Warranty::findOrFail($id);
        $this->authorizeForUser($request->user(), 'view', $warranty);

        return $warranty;
    }
}
