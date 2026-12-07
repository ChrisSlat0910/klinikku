<?php

namespace App\Services;

use App\Jobs\SendWaNotification;
use App\Models\WaNotification;

class NotificationService
{
    public function sendWa(int $clinicId, string $phone, string $type, string $message, string $event): bool
    {
        $key = hash('sha256', json_encode([$clinicId, $phone, $type, $event], JSON_THROW_ON_ERROR));
        $notification = WaNotification::withoutClinicScope()->firstOrCreate(['event_key' => $key], [
            'clinic_id' => $clinicId,
            'phone' => $phone,
            'type' => $type,
            'message' => $message,
            'status' => 'pending',
        ]);

        if ($notification->status !== 'sent') {
            SendWaNotification::dispatch($notification->id)->afterCommit();
        }

        return true;
    }
}
