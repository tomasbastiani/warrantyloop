<?php

namespace App\Services;

use App\Models\ProductModel;
use App\Models\SerialNumber;

class SerialValidator
{
    /** Uppercase, no whitespace, no repeated/edge hyphens. */
    public static function normalize(?string $serial): string
    {
        $s = mb_strtoupper((string) $serial);
        $s = preg_replace('/\s+/u', '', $s);
        $s = preg_replace('/-{2,}/', '-', $s);

        return trim($s, '-');
    }

    public static function isValidPattern(?string $pattern): bool
    {
        if (! $pattern) {
            return false;
        }

        return @preg_match(self::delimit($pattern), '') !== false;
    }

    private static function delimit(string $pattern): string
    {
        return '~^(?:'.str_replace('~', '\~', $pattern).')$~u';
    }

    /**
     * @return array{ok:bool, error:?string, serial_number:?SerialNumber}
     */
    public function validate(ProductModel $model, string $normalizedSerial): array
    {
        if ($normalizedSerial === '' || mb_strlen($normalizedSerial) > 80) {
            return $this->fail('Ingresá un número de serie válido.');
        }

        switch ($model->serial_validation) {
            case ProductModel::VALIDATION_PATTERN:
                if (! $model->serial_pattern || ! preg_match(self::delimit($model->serial_pattern), $normalizedSerial)) {
                    return $this->fail('El número de serie no tiene el formato esperado para este producto.');
                }

                return ['ok' => true, 'error' => null, 'serial_number' => null];

            case ProductModel::VALIDATION_LIST:
                $unit = SerialNumber::withoutGlobalScopes()
                    ->where('brand_id', $model->brand_id)
                    ->where('product_model_id', $model->id)
                    ->where('serial', $normalizedSerial)
                    ->first();
                if (! $unit) {
                    return $this->fail('No encontramos ese número de serie para este producto. Revisá la etiqueta.');
                }
                if ($unit->status === SerialNumber::STATUS_BLOCKED) {
                    return $this->fail('Este número de serie no se puede registrar. Contactá a soporte.');
                }

                return ['ok' => true, 'error' => null, 'serial_number' => $unit];

            default:
                return ['ok' => true, 'error' => null, 'serial_number' => null];
        }
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'serial_number' => null];
    }
}
