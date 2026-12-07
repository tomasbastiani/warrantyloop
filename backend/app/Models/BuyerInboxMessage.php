<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BuyerInboxMessage extends Model
{
    protected $table = 'buyer_inbox';

    protected $fillable = ['buyer_id', 'type', 'title', 'body', 'link', 'read_at'];

    protected $casts = ['buyer_id' => 'integer', 'read_at' => 'datetime'];
}
