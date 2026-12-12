<?php

namespace App\Models;

use App\Traits\HasClinicScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConsultationRoom extends Model
{
    use HasClinicScope;

    protected $fillable = ['clinic_id', 'name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** @return HasMany<QueueItem, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(QueueItem::class, 'room_id');
    }
}
