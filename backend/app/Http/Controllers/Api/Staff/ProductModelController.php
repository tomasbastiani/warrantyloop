<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ProductModelRequest;
use App\Models\ProductModel;
use App\Models\SerialNumber;
use App\Services\PhotoProcessor;
use App\Services\QrCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductModelController extends Controller
{
    public function __construct(private PhotoProcessor $photos)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $models = ProductModel::withCount(['serialNumbers', 'warranties'])
            ->when($request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->get();

        return response()->json($models);
    }

    public function store(ProductModelRequest $request): JsonResponse
    {
        $data = $request->safe()->except('image');
        $model = ProductModel::create($data + ['brand_id' => $request->user()->brand_id]);
        $this->saveImage($request, $model);

        return response()->json($model->fresh()->loadCount(['serialNumbers', 'warranties']), 201);
    }

    public function show(ProductModel $model): JsonResponse
    {
        return response()->json($model->loadCount(['serialNumbers', 'warranties']));
    }

    public function update(ProductModelRequest $request, ProductModel $model): JsonResponse
    {
        $model->update($request->safe()->except('image'));
        $this->saveImage($request, $model);

        return response()->json($model->fresh()->loadCount(['serialNumbers', 'warranties']));
    }

    public function destroy(ProductModel $model): JsonResponse
    {
        if ($model->warranties()->exists() || $model->serialNumbers()->exists()) {
            $model->update(['is_active' => false, 'is_registrable' => false]);

            return response()->json(['message' => 'El modelo tiene series o garantías: se desactivó en lugar de eliminarse.']);
        }
        if ($model->image_path) {
            Storage::disk('public')->delete($model->image_path);
        }
        $model->delete();

        return response()->json(['message' => 'Modelo eliminado.']);
    }

    public function qr(Request $request, ProductModel $model, QrCodeService $qr)
    {
        $format = $request->query('format') === 'svg' ? 'svg' : 'png';
        $out = $qr->render(QrCodeService::modelUrl($model->public_token), $format);

        return response($out['body'], 200, [
            'Content-Type' => $out['mime'],
            'Content-Disposition' => 'attachment; filename="qr-'.$model->sku.'.'.$format.'"',
        ]);
    }

    public function regenerateToken(ProductModel $model): JsonResponse
    {
        $model->update(['public_token' => ProductModel::newToken()]);

        return response()->json($model->fresh());
    }

    public function serials(Request $request, ProductModel $model): JsonResponse
    {
        $perPage = min((int) $request->query('per_page', 50), config('warrantyloop.pagination.max'));
        $serials = $model->serialNumbers()
            ->when($request->query('q'), fn ($q, $term) => $q->where('serial', 'like', '%'.mb_strtoupper($term).'%'))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('batch'), fn ($q, $b) => $q->where('batch', $b))
            ->orderBy('serial')
            ->paginate($perPage);

        return response()->json($serials);
    }

    /** CSV with serial + per-unit QR URL, for the printing house. */
    public function unitQrExport(Request $request, ProductModel $model): StreamedResponse
    {
        $request->validate(['batch' => 'nullable|string|max:40']);
        $batch = $request->input('batch');

        // Make sure every unit has a token.
        $model->serialNumbers()->whereNull('unit_token')->each(function (SerialNumber $s) {
            $s->update(['unit_token' => \Illuminate\Support\Str::random(32)]);
        });

        $query = $model->serialNumbers()->when($batch, fn ($q) => $q->where('batch', $batch))->orderBy('serial');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['serial', 'batch', 'manufactured_at', 'qr_url']);
            $query->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $s) {
                    fputcsv($out, [$s->serial, $s->batch, $s->manufactured_at?->format('d/m/Y'), QrCodeService::unitUrl($s->unit_token)]);
                }
            });
            fclose($out);
        }, "qr-unidades-{$model->sku}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function saveImage(Request $request, ProductModel $model): void
    {
        if (! $request->hasFile('image')) {
            return;
        }
        $stored = $this->photos->store($request->file('image'), 'public', "models/{$model->brand_id}");
        if ($model->image_path) {
            Storage::disk('public')->delete($model->image_path);
        }
        $model->update(['image_path' => $stored['path']]);
    }
}
