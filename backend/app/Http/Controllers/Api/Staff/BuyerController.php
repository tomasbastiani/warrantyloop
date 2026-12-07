<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\Buyer;
use App\Models\Claim;
use App\Services\PrivacyService;
use Illuminate\Http\Request;

class BuyerController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:120', 'province' => 'nullable|string|max:80', 'model_id' => 'nullable|integer',
            'marketing' => 'nullable|in:0,1', 'per_page' => 'nullable|integer|min:1|max:'.config('warrantyloop.pagination.max'),
        ]);

        $page = Buyer::query()
            ->withCount(['warranties', 'claims'])
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('email', 'like', '%'.mb_strtolower($t).'%')))
            ->when($request->query('province'), fn ($q, $p) => $q->where('province', $p))
            ->when($request->query('model_id'), fn ($q, $m) => $q->whereHas('warranties', fn ($w) => $w->where('product_model_id', $m)))
            ->when($request->query('marketing') !== null && $request->query('marketing') !== '', fn ($q) => $q->where('marketing_consent', $request->query('marketing') === '1'))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', config('warrantyloop.pagination.default')));

        return [
            'data' => collect($page->items())->map(fn (Buyer $b) => $this->row($b)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
        ];
    }

    public function show(Buyer $buyer)
    {
        $buyer->load(['warranties.productModel', 'claims']);

        return ['data' => $this->row($buyer) + [
            'phone' => $buyer->phone,
            'city' => $buyer->city,
            'privacy_consent_at' => $buyer->privacy_consent_at?->toIso8601String(),
            'marketing_consent_at' => $buyer->marketing_consent_at?->toIso8601String(),
            'last_login_at' => $buyer->last_login_at?->toIso8601String(),
            'warranties' => $buyer->warranties->map(fn ($w) => [
                'id' => $w->id, 'model' => $w->productModel?->name, 'serial' => $w->serial, 'status' => $w->status,
                'purchase_date' => $w->purchase_date?->toDateString(), 'warranty_end' => $w->warranty_end?->toDateString(),
            ]),
            'claims' => $buyer->claims->map(fn (Claim $c) => [
                'id' => $c->id, 'number' => $c->number, 'status' => $c->status, 'status_label' => Claim::STATUS_LABELS[$c->status] ?? $c->status,
                'created_at' => $c->created_at?->toIso8601String(),
            ]),
        ]];
    }

    /** CSV export (owner): only buyers with marketing consent; recorded. */
    public function export(Request $request, PrivacyService $privacy)
    {
        $rows = $privacy->marketingExportRows($request->user()->brand_id, $request->user()->id);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel opens UTF-8 correctly
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, 'compradores-marketing-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function row(Buyer $b): array
    {
        return [
            'id' => $b->id, 'name' => $b->name, 'email' => $b->isAnonymized() ? null : $b->email,
            'province' => $b->province, 'marketing_consent' => $b->marketing_consent,
            'anonymized' => $b->isAnonymized(), 'warranties_count' => $b->warranties_count ?? $b->warranties->count(),
            'claims_count' => $b->claims_count ?? $b->claims->count(), 'created_at' => $b->created_at?->toIso8601String(),
        ];
    }
}
