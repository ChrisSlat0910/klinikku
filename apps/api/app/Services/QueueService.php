<?php

namespace App\Services;

use App\Events\DisplayRefresh;
use App\Events\PatientCalled;
use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\Patient;
use App\Models\QueueItem;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class QueueService
{
    public function __construct(
        private NotificationService $notificationService,
        private ClinicCalendar $calendar,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerWalkIn(int $clinicId, int $doctorId, array $data): QueueItem
    {
        $queueItem = $this->createQueueItem($clinicId, $doctorId, [
            'patient_id' => $data['patient_id'] ?? null,
            'patient_name' => $data['patient_name'],
            'patient_phone' => $data['patient_phone'],
            'chief_complaint' => $data['chief_complaint'],
        ]);

        // Send WA notification
        $message = "Halo {$data['patient_name']}! Antrian Anda telah terdaftar.\n"
            ."No. Antrian: {$queueItem->queue_number}\n"
            ."Posisi: {$queueItem->position}\n"
            .'Pantau antrian: '.rtrim((string) (config('app.web_url') ?: config('app.url')), '/')."/q/{$queueItem->token}";

        $this->notificationService->sendWa(
            $clinicId,
            $data['patient_phone'],
            'queue_registered',
            $message,
            (string) $queueItem->id
        );

        $this->broadcastQueueUpdate($clinicId, $doctorId);

        return $queueItem;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerOnline(int $clinicId, int $doctorId, Patient $patient, array $data): QueueItem
    {
        $queueItem = $this->createQueueItem($clinicId, $doctorId, [
            'patient_id' => $patient->id,
            'patient_name' => $patient->name,
            'patient_phone' => $patient->phone,
            'chief_complaint' => $data['chief_complaint'],
        ]);

        $this->broadcastQueueUpdate($clinicId, $doctorId);

        return $queueItem;
    }

    /** @return array{QueueItem, bool} */
    public function checkInAppointment(int $clinicId, int $appointmentId): array
    {
        [$visit, $created] = DB::transaction(function () use ($clinicId, $appointmentId): array {
            Clinic::query()->lockForUpdate()->findOrFail($clinicId);
            $appointment = Appointment::where('clinic_id', $clinicId)->lockForUpdate()->findOrFail($appointmentId);
            if ($appointment->queue_item_id !== null) {
                return [QueueItem::where('clinic_id', $clinicId)->findOrFail($appointment->queue_item_id), false];
            }
            if ($appointment->status !== 'confirmed'
                || ! $appointment->scheduled_at->copy()->setTimezone($this->calendar->timezone($clinicId))->isSameDay($this->calendar->today($clinicId))) {
                throw new ConflictHttpException('Only confirmed appointments scheduled for today can be checked in.');
            }
            if (! User::where('clinic_id', $clinicId)->where('status', 'active')->whereKey($appointment->doctor_id)->exists()) {
                throw new ConflictHttpException('The assigned doctor is not active.');
            }
            $patient = Patient::where('clinic_id', $clinicId)->findOrFail($appointment->patient_id);
            $visit = $this->createQueueItem($clinicId, $appointment->doctor_id, [
                'patient_id' => $patient->id,
                'patient_name' => $patient->name,
                'patient_phone' => $patient->phone,
                'chief_complaint' => $appointment->notes ?? '',
            ]);
            $appointment->update(['queue_item_id' => $visit->id]);

            return [$visit, true];
        }, 3);
        if ($created) {
            $this->broadcastQueueUpdate($clinicId, $visit->doctor_id);
        }

        return [$visit, $created];
    }

    public function assignRoom(QueueItem $visit, ?int $roomId): QueueItem
    {
        $visit = DB::transaction(function () use ($visit, $roomId): QueueItem {
            $locked = $this->lockQueueItem($visit);
            $day = $this->calendar->today($locked->clinic_id)->toDateString();
            if (! in_array($locked->status, QueueItem::OPEN_STATUSES, true) || $locked->queue_date->toDateString() !== $day) {
                throw new ConflictHttpException('Only open visits for today can change rooms.');
            }
            if ($roomId !== null) {
                $room = ConsultationRoom::where('clinic_id', $locked->clinic_id)->findOrFail($roomId);
                if (! $room->is_active || $room->visits()->where('clinic_id', $locked->clinic_id)
                    ->where('id', '!=', $locked->id)->whereDate('queue_date', $day)
                    ->whereIn('status', QueueItem::OPEN_STATUSES)->exists()) {
                    throw new ConflictHttpException('This room is no longer available.');
                }
            }
            $locked->update(['room_id' => $roomId]);

            return $locked;
        }, 3);

        return $visit->load(['room', 'doctor']);
    }

    /** @param array<string, mixed> $attributes */
    private function createQueueItem(int $clinicId, int $doctorId, array $attributes): QueueItem
    {
        return DB::transaction(function () use ($clinicId, $doctorId, $attributes): QueueItem {
            Clinic::query()->lockForUpdate()->findOrFail($clinicId);
            User::where('clinic_id', $clinicId)->findOrFail($doctorId);
            $date = $this->calendar->today($clinicId)->toDateString();

            return QueueItem::create([
                ...$attributes,
                'clinic_id' => $clinicId,
                'doctor_id' => $doctorId,
                'queue_number' => $this->generateQueueNumber($clinicId, $date),
                'token' => $this->generateToken(),
                'position' => $this->getNextPosition($clinicId, $doctorId, $date),
                'status' => 'waiting',
                'queue_date' => $date,
            ]);
        }, 3);
    }

    public function callPatient(QueueItem $queueItem): QueueItem
    {
        $queueItem = DB::transaction(function () use ($queueItem): QueueItem {
            $locked = $this->lockQueueItem($queueItem);
            if ($locked->status !== 'waiting') {
                throw new ConflictHttpException('Queue item is not in waiting status.');
            }

            $locked->update(['status' => 'called', 'called_at' => now()]);
            $this->recalculatePositions($locked->clinic_id, $locked->doctor_id, $locked->queue_date->toDateString());

            return $locked;
        }, 3);
        Cache::forget("queue_status:{$queueItem->token}");

        $doctor = User::find($queueItem->doctor_id);
        $poliName = $doctor !== null ? $doctor->position ?? 'Poli' : 'Poli';

        broadcast(new PatientCalled(
            $queueItem->clinic_id,
            $queueItem->doctor_id,
            $queueItem->queue_number,
            $queueItem->patient_name,
            $poliName
        ));

        $this->broadcastQueueUpdate($queueItem->clinic_id, $queueItem->doctor_id);

        return $queueItem;
    }

    public function completeConsultation(QueueItem $queueItem): QueueItem
    {
        $queueItem = DB::transaction(function () use ($queueItem): QueueItem {
            $locked = $this->lockQueueItem($queueItem);
            if (! in_array($locked->status, ['called', 'in_progress'], true)) {
                throw new ConflictHttpException('Queue item cannot be completed from current status.');
            }

            $locked->update(['status' => 'done', 'completed_at' => now()]);
            Appointment::where('clinic_id', $locked->clinic_id)->where('queue_item_id', $locked->id)
                ->where('status', 'confirmed')->update(['status' => 'completed']);
            $this->recalculatePositions($locked->clinic_id, $locked->doctor_id, $locked->queue_date->toDateString());

            return $locked;
        }, 3);
        Cache::forget("queue_status:{$queueItem->token}");

        $this->broadcastQueueUpdate($queueItem->clinic_id, $queueItem->doctor_id);

        return $queueItem;
    }

    /** @param array<string, mixed> $measurements */
    public function recordVitals(QueueItem $visit, array $measurements): QueueItem
    {
        $visit = DB::transaction(function () use ($visit, $measurements): QueueItem {
            $locked = $this->lockQueueItem($visit);
            if (! in_array($locked->status, QueueItem::OPEN_STATUSES, true)) {
                throw new ConflictHttpException('Vital signs cannot be saved on a closed visit.');
            }
            $wasWaiting = $locked->status === 'waiting';
            $locked->update(['vital_signs' => $measurements, 'status' => 'in_progress']);
            if ($wasWaiting) {
                $this->recalculatePositions($locked->clinic_id, $locked->doctor_id, $locked->queue_date->toDateString());
            }

            return $locked;
        }, 3);
        $this->broadcastQueueUpdate($visit->clinic_id, $visit->doctor_id);

        return $visit;
    }

    public function transferQueue(QueueItem $queueItem, int $newDoctorId): QueueItem
    {
        [$queueItem, $oldDoctorId] = DB::transaction(function () use ($queueItem, $newDoctorId): array {
            $locked = $this->lockQueueItem($queueItem);
            $oldDoctorId = $locked->doctor_id;
            if ($oldDoctorId === $newDoctorId) {
                return [$locked, $oldDoctorId];
            }
            if (in_array($locked->status, ['done', 'skipped'], true)) {
                throw new ConflictHttpException('A closed queue item cannot be transferred.');
            }

            User::where('clinic_id', $locked->clinic_id)->findOrFail($newDoctorId);
            $date = $locked->queue_date->toDateString();
            $locked->update([
                'doctor_id' => $newDoctorId,
                'position' => $this->getNextPosition($locked->clinic_id, $newDoctorId, $date),
            ]);
            $this->recalculatePositions($locked->clinic_id, $oldDoctorId, $date);

            return [$locked, $oldDoctorId];
        }, 3);
        Cache::forget("queue_status:{$queueItem->token}");

        $this->broadcastQueueUpdate($queueItem->clinic_id, $oldDoctorId);
        $this->broadcastQueueUpdate($queueItem->clinic_id, $newDoctorId);

        return $queueItem;
    }

    private function lockQueueItem(QueueItem $queueItem): QueueItem
    {
        Clinic::query()->lockForUpdate()->findOrFail($queueItem->clinic_id);

        return QueueItem::query()->lockForUpdate()->findOrFail($queueItem->id);
    }

    private function recalculatePositions(int $clinicId, int $doctorId, string $date): void
    {
        $waitingItems = QueueItem::where('clinic_id', $clinicId)
            ->where('doctor_id', $doctorId)
            ->where('status', 'waiting')
            ->whereDate('queue_date', $date)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($waitingItems as $index => $item) {
            $newPosition = $index + 1;
            if ($item->position === $newPosition) {
                continue;
            }

            $item->update(['position' => $newPosition]);

            // Trigger WA reminders
            if ($newPosition === 3 || $newPosition === 1) {
                $type = $newPosition === 1 ? 'queue_position_1' : 'queue_position_3';
                $urgency = $newPosition === 1 ? 'Segera menuju poli!' : 'Bersiaplah!';
                $message = "Halo {$item->patient_name}! {$urgency}\n"
                    ."Posisi antrian Anda: {$newPosition}\n"
                    ."No. Antrian: {$item->queue_number}";

                $this->notificationService->sendWa(
                    $clinicId,
                    $item->patient_phone,
                    $type,
                    $message,
                    (string) $item->id
                );
            }

            // Invalidate public tracking cache
            DB::afterCommit(fn () => Cache::forget("queue_status:{$item->token}"));

            // Push notification via FCM will be implemented in mobile step
            // Log::info("Push notification queued for position {$newPosition}: {$item->patient_name}");
        }
    }

    private function broadcastQueueUpdate(int $clinicId, int $doctorId): void
    {
        Cache::forget("queue_snap:v2:{$clinicId}:{$doctorId}");
        $snapshot = $this->getQueueSnapshot($clinicId, $doctorId);

        broadcast(new QueueUpdated($clinicId, $doctorId, $snapshot));
        broadcast(new DisplayRefresh($clinicId, $snapshot));
    }

    /** @return array<string, mixed> */
    public function getQueueSnapshot(int $clinicId, int $doctorId): array
    {
        $cacheKey = "queue_snap:v2:{$clinicId}:{$doctorId}";

        /** @var array<string, mixed> */
        return Cache::remember($cacheKey, 30, function () use ($clinicId, $doctorId): array {
            $items = QueueItem::where('clinic_id', $clinicId)
                ->where('doctor_id', $doctorId)
                ->whereDate('queue_date', $this->calendar->today($clinicId)->toDateString())
                ->whereIn('status', ['waiting', 'called', 'in_progress'])
                ->orderBy('position')
                ->get(['id', 'queue_number', 'status', 'position'])
                ->toArray();

            return [
                'clinic_id' => $clinicId,
                'doctor_id' => $doctorId,
                'items' => $items,
                'waiting_count' => collect($items)->where('status', 'waiting')->count(),
                'updated_at' => now()->toISOString(),
            ];
        });
    }

    private function generateQueueNumber(int $clinicId, string $date): string
    {
        $count = QueueItem::where('clinic_id', $clinicId)
            ->whereDate('queue_date', $date)
            ->count();

        return str_pad((string) ($count + 1), 3, '0', STR_PAD_LEFT);
    }

    private function generateToken(): string
    {
        do {
            $token = 'KLK-'.strtoupper(Str::random(8));
        } while (QueueItem::withoutGlobalScope('clinic')->where('token', $token)->exists());

        return $token;
    }

    private function getNextPosition(int $clinicId, int $doctorId, string $date): int
    {
        $highestPosition = QueueItem::where('clinic_id', $clinicId)
            ->where('doctor_id', $doctorId)
            ->where('status', 'waiting')
            ->whereDate('queue_date', $date)
            ->max('position');

        return (int) $highestPosition + 1;
    }
}
