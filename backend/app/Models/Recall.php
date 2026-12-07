<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recall extends Model
{
    use BelongsToBrand;

    public const SEVERITIES = ['info', 'important', 'safety'];

    protected $fillable = ['brand_id', 'title', 'description', 'instructions', 'severity', 'criteria', 'status', 'published_at', 'closed_at'];

    protected $casts = ['brand_id' => 'integer', 'criteria' => 'array', 'published_at' => 'datetime', 'closed_at' => 'datetime'];

    public function notices(): HasMany
    {
        return $this->hasMany(RecallNotice::class);
    }
}
