<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Models\ProblemCategory;
use App\Models\ProductModel;
use App\Models\Recall;
use App\Models\Warranty;
use App\Services\RecallService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    private const IDENTIFIED = [Warranty::STATUS_ACTIVE, Warranty::STATUS_EXPIRED, Warranty::STATUS_PENDING];

    public function __invoke(Request $request, RecallService $recalls)
    {
        $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'model_id' => 'nullable|integer']);

        $to = Carbon::parse($request->query('to', today()->toDateString()))->endOfDay();
        $from = Carbon::parse($request->query('from', today()->subDays(29)->toDateString()))->startOfDay();
        if ($from->diffInDays($to) > 366) {
            $from = $to->copy()->subDays(365)->startOfDay();
        }
        $modelId = $request->integer('model_id') ?: null;
        $today = today();

        $w = fn () => Warranty::query()->when($modelId, fn ($q) => $q->where('product_model_id', $modelId));
        $c = fn () => Claim::query()->when($modelId, fn ($q) => $q->whereHas('warranty', fn ($w) => $w->where('product_model_id', $modelId)));

        // Registrations per day (zero-filled).
        $perDay = $w()->whereNotNull('registered_at')->whereBetween('registered_at', [$from, $to])
            ->selectRaw('DATE(registered_at) as d, COUNT(*) as n')->groupBy('d')->pluck('n', 'd');
        $series = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $series[] = ['date' => $d->toDateString(), 'count' => (int) ($perDay[$d->toDateString()] ?? 0)];
        }

        $models = ProductModel::orderBy('name')->pluck('name', 'id');

        // Identified buyers (distinct) by model and by province.
        $byModel = $w()->whereIn('status', self::IDENTIFIED)->selectRaw('product_model_id, COUNT(DISTINCT buyer_id) as buyers')
            ->groupBy('product_model_id')->get()
            ->map(fn ($r) => ['model_id' => (int) $r->product_model_id, 'model' => $models[$r->product_model_id] ?? '—', 'buyers' => (int) $r->buyers])
            ->sortByDesc('buyers')->values();
        $byProvince = $w()->whereIn('warranties.status', self::IDENTIFIED)->join('buyers', 'buyers.id', '=', 'warranties.buyer_id')
            ->selectRaw('buyers.province as province, COUNT(DISTINCT warranties.buyer_id) as buyers')->groupBy('buyers.province')->get()
            ->map(fn ($r) => ['province' => $r->province ?: 'Sin dato', 'buyers' => (int) $r->buyers])->sortByDesc('buyers')->values();

        // Claims.
        $openByStatus = $c()->whereIn('status', Claim::OPEN_STATUSES)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $periodClaims = $c()->whereBetween('created_at', [$from, $to])->get(['id', 'created_at', 'first_response_at', 'closed_at', 'problem_category_id']);
        $firstResponse = $periodClaims->whereNotNull('first_response_at')->map(fn ($x) => $x->created_at->diffInMinutes($x->first_response_at) / 60);
        $closeTimes = $periodClaims->whereNotNull('closed_at')->map(fn ($x) => $x->created_at->diffInMinutes($x->closed_at) / 1440);
        $categories = ProblemCategory::pluck('label', 'id');
        $topCategories = $periodClaims->groupBy('problem_category_id')->map(fn ($g, $id) => ['category' => $categories[$id] ?? '—', 'claims' => $g->count()])
            ->sortByDesc('claims')->take(5)->values();

        // Claim rate per model = claims / warranties (all time).
        $warrantiesPerModel = $w()->whereIn('status', [Warranty::STATUS_ACTIVE, Warranty::STATUS_EXPIRED])->selectRaw('product_model_id, COUNT(*) as n')->groupBy('product_model_id')->pluck('n', 'product_model_id');
        $claimsPerModel = $c()->join('warranties', 'warranties.id', '=', 'claims.warranty_id')
            ->selectRaw('warranties.product_model_id as m, COUNT(*) as n')->groupBy('warranties.product_model_id')->pluck('n', 'm');
        $claimRate = $warrantiesPerModel->map(fn ($n, $id) => [
            'model' => $models[$id] ?? '—', 'warranties' => (int) $n, 'claims' => (int) ($claimsPerModel[$id] ?? 0),
            'rate' => $n ? round(($claimsPerModel[$id] ?? 0) / $n * 100, 1) : 0,
        ])->sortByDesc('rate')->values();

        $activeRecalls = Recall::where('status', 'published')->orderByDesc('published_at')->get()
            ->map(fn (Recall $r) => ['id' => $r->id, 'title' => $r->title, 'severity' => $r->severity, 'stats' => $recalls->stats($r)]);

        return [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'model_id' => $modelId],
            'registrations_per_day' => $series,
            'registrations_total' => array_sum(array_column($series, 'count')),
            'active' => $w()->where('status', Warranty::STATUS_ACTIVE)->count(),
            'expiring_30' => $w()->where('status', Warranty::STATUS_ACTIVE)->whereDate('warranty_end', '>=', $today)->whereDate('warranty_end', '<=', $today->copy()->addDays(30))->count(),
            'review_pending' => $w()->where('status', Warranty::STATUS_PENDING)->count(),
            'buyers_by_model' => $byModel,
            'buyers_by_province' => $byProvince,
            'open_claims_by_status' => collect(Claim::OPEN_STATUSES)->map(fn ($s) => ['status' => $s, 'label' => Claim::STATUS_LABELS[$s], 'count' => (int) ($openByStatus[$s] ?? 0)]),
            'avg_first_response_hours' => $firstResponse->count() ? round($firstResponse->avg(), 1) : null,
            'avg_close_days' => $closeTimes->count() ? round($closeTimes->avg(), 1) : null,
            'top_categories' => $topCategories,
            'claim_rate_by_model' => $claimRate,
            'active_recalls' => $activeRecalls,
        ];
    }
}
