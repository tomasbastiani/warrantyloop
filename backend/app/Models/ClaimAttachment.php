<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClaimAttachment extends Model
{
    protected $fillable = ['claim_id', 'claim_message_id', 'uploaded_by_type', 'uploaded_by_id', 'path', 'mime', 'size'];

    protected $casts = ['claim_id' => 'integer', 'claim_message_id' => 'integer', 'uploaded_by_id' => 'integer', 'size' => 'integer'];

    protected $hidden = ['path'];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }
}
