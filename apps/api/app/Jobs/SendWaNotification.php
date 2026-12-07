<?php

namespace App\Jobs;

use App\Models\WaNotification;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class SendWaNotification implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $notificationId) {}

    public function uniqueId(): string
    {
        return (string) $this->notificationId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 15];
    }

    public function handle(): void
    {
        $notification = WaNotification::withoutClinicScope()->find($this->notificationId);
        if ($notification === null || $notification->status === 'sent') {
            return;
        }

        $notification->increment('attempts');
        $token = (string) config('services.fonnte.token');
        if ($token === '') {
            $this->fail(new RuntimeException('WhatsApp provider is not configured.'));

            return;
        }

        $response = Http::timeout(10)->asForm()->withHeaders(['Authorization' => $token])
            ->post(rtrim((string) config('services.fonnte.url', 'https://api.fonnte.com'), '/').'/send', [
                'target' => $notification->phone,
                'message' => $notification->message,
            ]);

        if (! $response->successful() || $response->json('status') === false) {
            throw new RuntimeException('WhatsApp provider rejected delivery.');
        }

        $notification->update(['status' => 'sent', 'sent_at' => now(), 'error_message' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        WaNotification::withoutClinicScope()->whereKey($this->notificationId)->where('status', '!=', 'sent')
            ->update(['status' => 'failed', 'error_message' => 'WhatsApp delivery failed.']);
    }
}
