<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SentAlert extends Model
{
    protected $fillable = ['warranty_id', 'type', 'offset_days', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];
}
