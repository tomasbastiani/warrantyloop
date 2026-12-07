<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecallNotice extends Model
{
    protected $fillable = ['recall_id', 'warranty_id', 'buyer_id', 'sent_at', 'seen_at', 'acknowledged_at', 'resolved_at'];

    protected $casts = ['recall_id' => 'integer', 'warranty_id' => 'integer', 'buyer_id' => 'integer', 'sent_at' => 'datetime', 'seen_at' => 'datetime', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function recall(): BelongsTo
    {
        return $this->belongsTo(Recall::class);
    }

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }
}
