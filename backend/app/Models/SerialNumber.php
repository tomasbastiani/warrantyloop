<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerialNumber extends Model
{
    use BelongsToBrand, HasFactory;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_REGISTERED = 'registered';

    public const STATUS_BLOCKED = 'blocked';

    protected $fillable = ['brand_id', 'product_model_id', 'serial_import_id', 'serial', 'batch', 'manufactured_at', 'unit_token', 'status'];

    protected $casts = ['brand_id' => 'integer', 'product_model_id' => 'integer', 'serial_import_id' => 'integer', 'manufactured_at' => 'date:Y-m-d'];

    public function productModel(): BelongsTo
    {
        return $this->belongsTo(ProductModel::class);
    }
}
