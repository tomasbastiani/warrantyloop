<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;

class DataRequest extends Model
{
    use BelongsToBrand;

    protected $fillable = ['brand_id', 'buyer_id', 'type', 'status', 'processed_at'];

    protected $casts = ['processed_at' => 'datetime'];
}
