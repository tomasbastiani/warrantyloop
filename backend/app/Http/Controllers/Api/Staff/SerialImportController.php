<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\SerialImport;
use App\Services\SerialImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SerialImportController extends Controller
{
    public function __construct(private SerialImportService $service)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json(SerialImport::latest('id')->limit(50)->get());
    }

    public function template()
    {
        return response($this->service->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-series.csv"',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:10240']);

        return response()->json($this->service->preview($request->user(), $request->file('file')), 201);
    }

    public function apply(SerialImport $serialImport): JsonResponse
    {
        return response()->json($this->service->apply($serialImport));
    }

    public function rollback(SerialImport $serialImport): JsonResponse
    {
        $r = $this->service->rollback($serialImport);
        $msg = "Se eliminaron {$r['removed']} series.".($r['kept'] ? " Se conservaron {$r['kept']} ya registradas por compradores." : '');

        return response()->json(['message' => $msg, 'import' => $r['import'], 'removed' => $r['removed'], 'kept' => $r['kept']]);
    }
}
