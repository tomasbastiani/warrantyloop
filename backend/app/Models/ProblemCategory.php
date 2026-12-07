<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;

class ProblemCategory extends Model
{
    use BelongsToBrand;

    public const DEFAULTS = [
        'No enciende', 'Pierde potencia', 'Ruido o vibración anormal', 'Recalienta',
        'Batería o cargador', 'Rotura de pieza', 'Otro',
    ];

    protected $fillable = ['brand_id', 'label', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];
}
