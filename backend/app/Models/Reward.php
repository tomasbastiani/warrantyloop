<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;

class Reward extends Model
{
    use BelongsToBrand;

    protected $fillable = ['brand_id', 'name', 'type', 'months', 'points_cost', 'applicable_categories', 'is_active'];

    protected $casts = ['applicable_categories' => 'array', 'is_active' => 'boolean', 'months' => 'integer', 'points_cost' => 'integer'];
}
