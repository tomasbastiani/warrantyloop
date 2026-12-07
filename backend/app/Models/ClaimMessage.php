<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClaimMessage extends Model
{
    public const PUBLIC = 'public';

    public const INTERNAL = 'internal';

    protected $fillable = ['claim_id', 'author_type', 'author_id', 'body', 'visibility'];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ClaimAttachment::class);
    }
}
