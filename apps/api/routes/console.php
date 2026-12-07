<?php

use App\Jobs\SendWaNotification;
use App\Models\WaNotification;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('notifications:recover-pending', function (): void {
    WaNotification::withoutClinicScope()
        ->where('status', 'pending')
        ->whereNotNull('event_key')
        ->where('updated_at', '<=', now()->subMinutes(5))
        ->chunkById(100, function ($notifications): void {
            foreach ($notifications as $notification) {
                SendWaNotification::dispatch($notification->id);
            }
        });
})->purpose('Enqueue pending WhatsApp deliveries that were not picked up');

Schedule::command('notifications:recover-pending')->everyFiveMinutes()->withoutOverlapping();
