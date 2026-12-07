<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarrantyExtension extends Model
{
    public const SOURCES = ['goodwill', 'promo', 'points', 'purchase_external'];

    protected $fillable = ['warranty_id', 'months', 'source', 'reference', 'created_by', 'notes'];

    protected $casts = ['warranty_id' => 'integer', 'created_by' => 'integer', 'months' => 'integer'];

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class);
    }
}
