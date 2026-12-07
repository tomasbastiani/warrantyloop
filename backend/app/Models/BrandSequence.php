<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class BrandSequence extends Model
{
    protected $fillable = ['brand_id', 'name', 'year', 'value'];

    /** Next value of a per-brand, per-year counter (row lock, safe under concurrency). */
    public static function next(int $brandId, string $name, int $year): int
    {
        return DB::transaction(function () use ($brandId, $name, $year) {
            $row = self::query()->where(['brand_id' => $brandId, 'name' => $name, 'year' => $year])->lockForUpdate()->first();
            if (! $row) {
                $row = self::create(['brand_id' => $brandId, 'name' => $name, 'year' => $year, 'value' => 0]);
            }
            $row->increment('value');

            return (int) $row->value;
        });
    }
}
