<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\RecallRequest;
use App\Models\ProductModel;
use App\Models\Recall;
use App\Models\RecallNotice;
use App\Services\RecallService;
use Illuminate\Http\Request;

class RecallController extends Controller
{
    public function __construct(private RecallService $recalls)
    {
    }

    public function index()
    {
        return ['data' => Recall::orderByDesc('id')->get()->map(fn (Recall $r) => $this->payload($r))];
    }

    public function store(RecallRequest $request)
    {
        $this->checkModels($request->input('criteria.product_model_ids', []));

        return response()->json(['data' => $this->payload($this->recalls->create($request->validated()))], 201);
    }

    public function show(Recall $recall)
    {
        return ['data' => $this->payload($recall, true)];
    }

    public function update(RecallRequest $request, Recall $recall)
    {
        $this->checkModels($request->input('criteria.product_model_ids', []));

        return ['data' => $this->payload($this->recalls->update($recall, $request->validated()), true)];
    }

    public function destroy(Recall $recall)
    {
        $this->recalls->delete($recall);

        return response()->noContent();
    }

    /** Scope preview: counts plus a paginated list of reached warranties. */
    public function preview(Request $request, Recall $recall)
    {
        $page = $this->recalls->matching($recall)
            ->with(['buyer' => fn ($q) => $q->withoutGlobalScopes(), 'productModel' => fn ($q) => $q->withoutGlobalScopes(), 'serialNumber' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('warranties.id')
            ->paginate(min($request->integer('per_page', 20), config('warrantyloop.pagination.max')));

        return [
            'counts' => $this->recalls->counts($recall),
            'data' => collect($page->items())->map(fn ($w) => [
                'warranty_id' => $w->id, 'serial' => $w->serial, 'status' => $w->status,
                'model' => $w->productModel?->name, 'batch' => $w->serialNumber?->batch,
                'manufactured_at' => $w->serialNumber?->manufactured_at,
                'buyer' => $w->buyer ? ['name' => $w->buyer->name, 'email' => $w->buyer->email, 'province' => $w->buyer->province] : null,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
        ];
    }

    public function publish(Recall $recall)
    {
        $count = $this->recalls->publish($recall);

        return ['data' => $this->payload($recall->refresh(), true), 'notices' => $count];
    }

    public function close(Recall $recall)
    {
        return ['data' => $this->payload($this->recalls->close($recall), true)];
    }

    public function notices(Request $request, Recall $recall)
    {
        $state = $request->query('state');
        $page = RecallNotice::where('recall_id', $recall->id)
            ->with(['buyer' => fn ($q) => $q->withoutGlobalScopes(), 'warranty' => fn ($q) => $q->withoutGlobalScopes()->with(['productModel' => fn ($m) => $m->withoutGlobalScopes()])])
            ->when($state === 'pending', fn ($q) => $q->whereNull('acknowledged_at')->whereNull('resolved_at'))
            ->when($state === 'acknowledged', fn ($q) => $q->whereNotNull('acknowledged_at')->whereNull('resolved_at'))
            ->when($state === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
            ->orderBy('id')
            ->paginate(min($request->integer('per_page', 20), config('warrantyloop.pagination.max')));

        return [
            'data' => collect($page->items())->map(fn (RecallNotice $n) => $this->noticePayload($n)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
        ];
    }

    public function updateNotice(Request $request, int $id)
    {
        $data = $request->validate(['resolved' => 'required|boolean']);
        $notice = RecallNotice::whereHas('recall')->findOrFail($id); // recall is brand-scoped

        $notice = $this->recalls->setResolved($notice, (bool) $data['resolved']);
        $notice->load(['buyer' => fn ($q) => $q->withoutGlobalScopes(), 'warranty' => fn ($q) => $q->withoutGlobalScopes()->with(['productModel' => fn ($m) => $m->withoutGlobalScopes()])]);

        return ['data' => $this->noticePayload($notice)];
    }

    private function payload(Recall $r, bool $full = false): array
    {
        $out = [
            'id' => $r->id, 'title' => $r->title, 'severity' => $r->severity, 'status' => $r->status,
            'description' => $r->description, 'instructions' => $r->instructions, 'criteria' => $r->criteria,
            'published_at' => $r->published_at?->toIso8601String(), 'closed_at' => $r->closed_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'stats' => $r->status === 'draft' ? null : $this->recalls->stats($r),
        ];
        if ($full && $r->status === 'draft') {
            $out['counts'] = $this->recalls->counts($r);
        }

        return $out;
    }

    private function noticePayload(RecallNotice $n): array
    {
        return [
            'id' => $n->id, 'warranty_id' => $n->warranty_id, 'serial' => $n->warranty?->serial, 'model' => $n->warranty?->productModel?->name,
            'buyer' => $n->buyer ? ['name' => $n->buyer->name, 'email' => $n->buyer->email, 'phone' => $n->buyer->phone, 'province' => $n->buyer->province] : null,
            'sent_at' => $n->sent_at?->toIso8601String(), 'seen_at' => $n->seen_at?->toIso8601String(),
            'acknowledged_at' => $n->acknowledged_at?->toIso8601String(), 'resolved_at' => $n->resolved_at?->toIso8601String(),
        ];
    }

    private function checkModels(array $ids): void
    {
        $ids = array_unique(array_map('intval', $ids));
        if ($ids && ProductModel::whereIn('id', $ids)->count() !== count($ids)) {
            abort(response()->json(['message' => 'Hay modelos que no pertenecen a tu marca.', 'errors' => ['criteria.product_model_ids' => ['Modelo inválido.']]], 422));
        }
    }
}
