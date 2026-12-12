<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\QueueItem;
use App\Models\User;
use App\Services\ClinicCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class DisplayController extends BaseController
{
    public function __construct(private ClinicCalendar $calendar) {}

    public function show(int $clinicId, int $doctorId): JsonResponse
    {
        $cacheKey = "display:v2:{$clinicId}:{$doctorId}";

        /** @var array<string, mixed> */
        $data = Cache::remember($cacheKey, 10, function () use ($clinicId, $doctorId): array {
            $date = $this->calendar->today($clinicId)->toDateString();
            $called = QueueItem::withoutGlobalScope('clinic')
                ->where('clinic_id', $clinicId)
                ->where('doctor_id', $doctorId)
                ->where('status', 'called')
                ->whereDate('queue_date', $date)
                ->orderByDesc('called_at')
                ->first(['queue_number', 'called_at']);

            $waiting = QueueItem::withoutGlobalScope('clinic')
                ->where('clinic_id', $clinicId)
                ->where('doctor_id', $doctorId)
                ->where('status', 'waiting')
                ->whereDate('queue_date', $date)
                ->orderBy('position')
                ->take(5)
                ->get(['queue_number', 'position']);

            $doctor = User::where('clinic_id', $clinicId)->find($doctorId);

            return [
                'clinic_id' => $clinicId,
                'doctor_id' => $doctorId,
                'doctor_name' => $doctor instanceof User ? $doctor->name : 'Dokter',
                'now_serving' => $called ? [
                    'queue_number' => $called->queue_number,
                ] : null,
                'next_queue' => $waiting->map(fn (QueueItem $item) => [
                    'queue_number' => $item->queue_number,
                    'position' => $item->position,
                ]),
                'updated_at' => now()->toISOString(),
            ];
        });

        return $this->success($data);
    }
}
