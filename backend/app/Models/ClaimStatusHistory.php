<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClaimStatusHistory extends Model
{
    protected $table = 'claim_status_history';

    protected $fillable = ['claim_id', 'actor_type', 'actor_id', 'from_status', 'to_status', 'note'];
}
