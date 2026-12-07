<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Resources\WarrantyResource;
use App\Models\Warranty;
use App\Models\WarrantyExtension;
use App\Services\WarrantyRegistrar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class WarrantyController extends Controller
{
    public function __construct(private WarrantyRegistrar $registrar)
    {
        WarrantyResource::$forStaff = true;
    }

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['pending_review', 'active', 'rejected', 'expired', 'voided'])],
            'model' => 'nullable|integer',
            'province' => 'nullable|string|max:80',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'expiring_in_days' => 'nullable|integer|min:0|max:3650',
            'q' => 'nullable|string|max:190',
            'per_page' => 'nullable|integer|min:1|max:'.config('warrantyloop.pagination.max'),
        ]);

        $query = Warranty::with(['productModel', 'buyer'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('model'), fn ($q, $m) => $q->where('product_model_id', $m))
            ->when($request->query('province'), fn ($q, $p) => $q->whereHas('buyer', fn ($b) => $b->where('province', $p)))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('registered_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('registered_at', '<=', $d))
            ->when($request->query('expiring_in_days') !== null && $request->query('expiring_in_days') !== '', fn ($q) => $q
                ->where('status', Warranty::STATUS_ACTIVE)
                ->whereBetween('warranty_end', [today()->toDateString(), today()->addDays((int) $request->query('expiring_in_days'))->toDateString()]))
            ->when($request->query('q'), function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    $w->where('serial', 'like', '%'.mb_strtoupper(trim($term)).'%')
                        ->orWhereHas('buyer', fn ($b) => $b->where('email', 'like', '%'.mb_strtolower(trim($term)).'%'));
                });
            });

        $query->when($request->query('status') === 'pending_review', fn ($q) => $q->orderBy('registered_at'), fn ($q) => $q->orderByDesc('registered_at'));

        return WarrantyResource::collection($query->paginate($request->integer('per_page', config('warrantyloop.pagination.default'))));
    }

    public function show(Warranty $warranty): WarrantyResource
    {
        return new WarrantyResource($warranty->load(['productModel', 'buyer', 'extensions', 'claims', 'recallNotices.recall', 'reviewer', 'serialNumber']));
    }

    public function approve(Request $request, Warranty $warranty): WarrantyResource
    {
        return $this->show($this->registrar->approve($warranty, $request->user()));
    }

    public function reject(Request $request, Warranty $warranty): WarrantyResource
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:500']);

        return $this->show($this->registrar->reject($warranty, $request->user(), $data['reason']));
    }

    public function void(Request $request, Warranty $warranty): WarrantyResource
    {
        $data = $request->validate(['reason' => 'nullable|string|max:500']);

        return $this->show($this->registrar->void($warranty, $request->user(), $data['reason'] ?? null));
    }

    public function addExtension(Request $request, Warranty $warranty): WarrantyResource
    {
        $data = $request->validate([
            'months' => 'required|integer|min:1|max:120',
            'source' => 'required|in:'.implode(',', WarrantyExtension::SOURCES),
            'reference' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
        ], [], ['months' => 'meses', 'source' => 'origen']);

        return $this->show($this->registrar->addExtension($warranty, (int) $data['months'], $data['source'], $request->user(), $data['reference'] ?? null, $data['notes'] ?? null));
    }

    public function receipt(Warranty $warranty)
    {
        abort_unless($warranty->receipt_path && Storage::disk('private')->exists($warranty->receipt_path), 404);

        return Storage::disk('private')->response($warranty->receipt_path, 'ticket', ['Cache-Control' => 'private, no-store']);
    }
}
