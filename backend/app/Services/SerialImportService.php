<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\ProductModel;
use App\Models\SerialImport;
use App\Models\SerialNumber;
use App\Models\StaffUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * CSV import of manufactured serials in two steps: preview (validate, nothing
 * written to serial_numbers) and apply. An applied import can be rolled back
 * (serials already registered by a buyer are kept).
 */
class SerialImportService
{
    public const COLUMNS = ['sku', 'serial', 'batch', 'manufactured_at'];

    public const MAX_ROWS = 50000;

    private const MAX_STORED_ERRORS = 200;

    public function template(): string
    {
        return implode(',', self::COLUMNS)."\n".
            "FA-TP650,FA-TP650-2601-000001,2601,15/01/2026\n".
            "FA-TP650,FA-TP650-2601-000002,2601,15/01/2026\n";
    }

    public function preview(StaffUser $user, UploadedFile $file): SerialImport
    {
        $path = $file->store("{$user->brand_id}/serial-imports", 'private');
        $import = SerialImport::create([
            'brand_id' => $user->brand_id,
            'user_id' => $user->id,
            'file_path' => $path,
            'status' => 'preview',
        ]);

        $result = $this->analyse($import);
        $import->update([
            'rows_total' => $result['total'],
            'rows_ok' => count($result['valid']),
            'rows_error' => $result['error_count'],
            'errors' => $result['errors'],
            'status' => $result['total'] === 0 ? 'failed' : 'preview',
        ]);

        return $import;
    }

    public function apply(SerialImport $import): SerialImport
    {
        if ($import->status !== 'preview') {
            throw new DomainException('Solo se puede aplicar una importación en vista previa.');
        }

        // Re-validate: serials may have been added since the preview.
        $result = $this->analyse($import);
        if (! $result['valid']) {
            throw new DomainException('No hay filas válidas para importar.');
        }

        DB::transaction(function () use ($import, $result) {
            $now = now();
            foreach (array_chunk($result['valid'], 500) as $chunk) {
                SerialNumber::insert(array_map(fn ($row) => [
                    'brand_id' => $import->brand_id,
                    'product_model_id' => $row['product_model_id'],
                    'serial_import_id' => $import->id,
                    'serial' => $row['serial'],
                    'batch' => $row['batch'],
                    'manufactured_at' => $row['manufactured_at'],
                    'unit_token' => Str::random(32),
                    'status' => SerialNumber::STATUS_AVAILABLE,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }
            $import->update([
                'status' => 'applied',
                'rows_total' => $result['total'],
                'rows_ok' => count($result['valid']),
                'rows_error' => $result['error_count'],
                'errors' => $result['errors'],
            ]);
        });

        return $import->fresh();
    }

    /** @return array{import:SerialImport, removed:int, kept:int} */
    public function rollback(SerialImport $import): array
    {
        if ($import->status !== 'applied') {
            throw new DomainException('Solo se puede deshacer una importación aplicada.');
        }

        return DB::transaction(function () use ($import) {
            $query = SerialNumber::where('serial_import_id', $import->id);
            $kept = (clone $query)->where('status', SerialNumber::STATUS_REGISTERED)->count();
            $removed = (clone $query)->where('status', '!=', SerialNumber::STATUS_REGISTERED)->delete();
            $import->update(['status' => 'rolled_back']);

            return ['import' => $import->fresh(), 'removed' => $removed, 'kept' => $kept];
        });
    }

    /**
     * @return array{total:int, valid:array<int,array>, errors:array<int,array>, error_count:int}
     */
    private function analyse(SerialImport $import): array
    {
        $content = Storage::disk('private')->get($import->file_path);
        if ($content === null) {
            throw new DomainException('No se encontró el archivo de la importación.');
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // BOM
        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        $delimiter = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';

        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines) ?? '', $delimiter));
        $missing = array_diff(['sku', 'serial'], $header);
        if ($missing) {
            return ['total' => 0, 'valid' => [], 'errors' => [['row' => 1, 'error' => 'Faltan columnas: '.implode(', ', $missing).'. Usá la plantilla.']], 'error_count' => 1];
        }
        $idx = array_flip($header);

        $models = ProductModel::withoutGlobalScopes()->where('brand_id', $import->brand_id)->get()->keyBy(fn ($m) => mb_strtoupper($m->sku));

        $rows = [];
        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cols = str_getcsv($line, $delimiter);
            $rows[] = [
                'row' => $i + 2,
                'sku' => mb_strtoupper(trim($cols[$idx['sku']] ?? '')),
                'serial' => SerialValidator::normalize($cols[$idx['serial']] ?? ''),
                'batch' => isset($idx['batch']) ? trim($cols[$idx['batch']] ?? '') : '',
                'manufactured_at' => isset($idx['manufactured_at']) ? trim($cols[$idx['manufactured_at']] ?? '') : '',
            ];
        }

        if (count($rows) > self::MAX_ROWS) {
            return ['total' => count($rows), 'valid' => [], 'errors' => [['row' => 0, 'error' => 'El archivo supera el máximo de '.self::MAX_ROWS.' filas.']], 'error_count' => count($rows)];
        }

        $existing = [];
        foreach (array_chunk(array_column($rows, 'serial'), 1000) as $chunk) {
            foreach (SerialNumber::withoutGlobalScopes()->where('brand_id', $import->brand_id)->whereIn('serial', $chunk)->pluck('serial') as $s) {
                $existing[$s] = true;
            }
        }

        $valid = [];
        $errors = [];
        $errorCount = 0;
        $seen = [];
        foreach ($rows as $r) {
            $error = null;
            $model = $models[$r['sku']] ?? null;
            $date = null;
            if (! $model) {
                $error = "SKU \"{$r['sku']}\" inexistente.";
            } elseif ($r['serial'] === '' || mb_strlen($r['serial']) > 80) {
                $error = 'Número de serie vacío o demasiado largo.';
            } elseif ($model->serial_validation === ProductModel::VALIDATION_PATTERN && $model->serial_pattern && ! preg_match('~^(?:'.str_replace('~', '\~', $model->serial_pattern).')$~u', $r['serial'])) {
                $error = "El serie {$r['serial']} no cumple el formato del modelo.";
            } elseif (isset($seen[$r['serial']])) {
                $error = "Serie {$r['serial']} repetido en el archivo (fila {$seen[$r['serial']]}).";
            } elseif (isset($existing[$r['serial']])) {
                $error = "Serie {$r['serial']} ya cargado.";
            } elseif ($r['manufactured_at'] !== '' && ! ($date = $this->parseDate($r['manufactured_at']))) {
                $error = "Fecha de fabricación inválida: {$r['manufactured_at']} (usá dd/mm/aaaa).";
            } elseif (mb_strlen($r['batch']) > 40) {
                $error = 'Lote demasiado largo.';
            }

            if ($error) {
                $errorCount++;
                if (count($errors) < self::MAX_STORED_ERRORS) {
                    $errors[] = ['row' => $r['row'], 'error' => $error];
                }

                continue;
            }
            $seen[$r['serial']] = $r['row'];
            $valid[] = [
                'product_model_id' => $model->id,
                'serial' => $r['serial'],
                'batch' => $r['batch'] !== '' ? $r['batch'] : null,
                'manufactured_at' => $date,
            ];
        }

        return ['total' => count($rows), 'valid' => $valid, 'errors' => $errors, 'error_count' => $errorCount];
    }

    private function parseDate(string $value): ?string
    {
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $value);
                if ($d && $d->format($format) === $value) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
                // try next format
            }
        }

        return null;
    }
}
