<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;

class BuyerLoginCode extends Model
{
    use BelongsToBrand;

    protected $fillable = ['brand_id', 'email', 'code_hash', 'expires_at', 'attempts', 'used_at', 'ip_hash'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime', 'attempts' => 'integer'];

    protected $hidden = ['code_hash'];
}
