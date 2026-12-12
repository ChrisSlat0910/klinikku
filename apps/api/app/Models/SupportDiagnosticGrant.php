<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportDiagnosticGrant extends Model
{
    protected $fillable = ['support_ticket_id', 'requested_by', 'approved_by', 'status', 'reason', 'expires_at'];

    protected $casts = ['expires_at' => 'immutable_datetime'];

    protected $attributes = ['status' => 'requested'];

    /** @return BelongsTo<SupportTicket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function currentStatus(): string
    {
        if (in_array($this->status, ['requested', 'approved', 'active'], true) && $this->expires_at->lte(now())) {
            return 'expired';
        }

        return $this->status;
    }
}
