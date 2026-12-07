<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Redemption extends Model
{
    protected $fillable = ['buyer_id', 'reward_id', 'warranty_id', 'points', 'warranty_extension_id'];

    protected $casts = ['buyer_id' => 'integer', 'reward_id' => 'integer', 'warranty_id' => 'integer', 'points' => 'integer', 'warranty_extension_id' => 'integer'];

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class);
    }
}
