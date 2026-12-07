<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SerialImport extends Model
{
    use BelongsToBrand;

    protected $fillable = ['brand_id', 'user_id', 'file_path', 'status', 'rows_total', 'rows_ok', 'rows_error', 'errors'];

    protected $casts = ['brand_id' => 'integer', 'user_id' => 'integer', 'rows_total' => 'integer', 'rows_ok' => 'integer', 'rows_error' => 'integer', 'errors' => 'array'];

    protected $hidden = ['file_path'];

    public function serialNumbers(): HasMany
    {
        return $this->hasMany(SerialNumber::class);
    }
}
