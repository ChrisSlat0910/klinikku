<?php

namespace App\Services;

use App\Jobs\SendWaNotification;
use App\Models\WaNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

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
            DB::afterCommit(function () use ($notification): void {
                try {
                    SendWaNotification::dispatch($notification->id);
                } catch (Throwable) {
                    Log::warning('WhatsApp delivery could not be enqueued.', ['notification_id' => $notification->id]);
                }
            });
        }

        return true;
    }
}
