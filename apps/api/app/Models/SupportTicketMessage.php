<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportTicketMessage extends Model
{
    protected $fillable = ['operator_id', 'message', 'internal'];

    protected $casts = ['internal' => 'boolean'];
}
