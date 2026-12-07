<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;

class UsageEvent extends Model
{
    use BelongsToBrand;

    protected $fillable = ['brand_id', 'type', 'payload'];

    protected $casts = ['payload' => 'array'];

    /** Payloads must only hold ids and technical data, never personal data. */
    public static function record(int $brandId, string $type, array $payload = []): self
    {
        return self::create(['brand_id' => $brandId, 'type' => $type, 'payload' => $payload]);
    }
}
