<?php

namespace App\Services;

use App\Jobs\SendAppointmentReminderJob;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\StaffSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AppointmentService
{
    public function __construct(
        private NotificationService $notificationService,
        private ClinicCalendar $calendar,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAvailableSlots(int $clinicId, int $doctorId, string $date): array
    {
        $slots = [];
        $day = Carbon::parse($date, $this->calendar->timezone($clinicId))->startOfDay();

        $bookedSlots = Appointment::where('clinic_id', $clinicId)
            ->where('doctor_id', $doctorId)
            ->where('scheduled_at', '>', $day->copy()->utc()->subMinutes(120))
            ->where('scheduled_at', '<', $day->copy()->addDay()->utc())
            ->whereIn('status', ['confirmed'])
            ->get(['scheduled_at', 'duration_minutes']);

        foreach ($this->workingHours($clinicId, $doctorId, $day) as [$start, $end]) {
            for ($current = $start; $current->copy()->addMinutes(15)->lte($end); $current->addMinutes(15)) {
                $slotEnd = $current->copy()->addMinutes(15);
                $isBooked = $bookedSlots->contains(function (Appointment $appointment) use ($current, $slotEnd): bool {
                    $bookedStart = Carbon::parse($appointment->scheduled_at);

                    return $bookedStart->lt($slotEnd)
                        && $bookedStart->addMinutes($appointment->duration_minutes ?? 15)->gt($current);
                });

                $slots[$current->getTimestamp()] = [
                    'time' => $current->format('H:i'),
                    'datetime' => $current->toISOString(),
                    'available' => $current->isFuture() && ! $isBooked,
                ];
            }
        }

        ksort($slots);

        return array_values($slots);
    }

    /** @return list<array{Carbon, Carbon}> */
    private function workingHours(int $clinicId, int $doctorId, Carbon $day): array
    {
        $schedules = StaffSchedule::where('clinic_id', $clinicId)->where('user_id', $doctorId)
            ->where('is_active', true)->get(['day_of_week', 'start_time', 'end_time']);
        if ($schedules->isEmpty()) {
            return [[$day->copy()->setTime(8, 0), $day->copy()->setTime(17, 0)]];
        }

        $windows = [];
        foreach ($schedules->where('day_of_week', strtolower($day->format('D'))) as $schedule) {
            $windows[] = [
                Carbon::parse($day->toDateString().' '.$schedule->start_time, $day->timezone),
                Carbon::parse($day->toDateString().' '.$schedule->end_time, $day->timezone),
            ];
        }

        return $windows;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function book(int $clinicId, array $data): Appointment
    {
        $duration = (int) ($data['duration_minutes'] ?? 15);

        $appointment = DB::transaction(function () use ($clinicId, $data, $duration): Appointment {
            Clinic::query()->lockForUpdate()->findOrFail($clinicId);
            User::where('clinic_id', $clinicId)->lockForUpdate()->findOrFail($data['doctor_id']);

            $zone = $this->calendar->timezone($clinicId);
            $start = Carbon::parse($data['scheduled_at'], $zone)->utc();
            $end = $start->copy()->addMinutes($duration);
            $day = $start->copy()->setTimezone($zone)->startOfDay();
            $working = collect($this->workingHours($clinicId, $data['doctor_id'], $day))
                ->contains(fn (array $window): bool => $start->gte($window[0]) && $end->lte($window[1]));
            if (! $working) {
                throw new \RuntimeException('SLOT_NO_LONGER_AVAILABLE');
            }

            $conflict = Appointment::where('clinic_id', $clinicId)
                ->where('doctor_id', $data['doctor_id'])
                ->where('status', 'confirmed')
                ->where('scheduled_at', '>', $start->copy()->subMinutes(120))
                ->where('scheduled_at', '<', $end)
                ->get(['scheduled_at', 'duration_minutes'])
                ->contains(fn (Appointment $existing): bool => Carbon::parse($existing->scheduled_at)
                    ->addMinutes($existing->duration_minutes ?? 15)->gt($start));

            if ($conflict) {
                throw new \RuntimeException('SLOT_NO_LONGER_AVAILABLE');
            }

            return Appointment::create([
                'clinic_id' => $clinicId,
                'doctor_id' => $data['doctor_id'],
                'patient_id' => $data['patient_id'],
                'scheduled_at' => $start,
                'duration_minutes' => $duration,
                'notes' => $data['notes'] ?? null,
                'status' => 'confirmed',
            ]);
        }, 3);

        $appointment->load(['patient', 'doctor']);

        // Send WA confirmation
        $patient = $appointment->patient;
        $doctor = $appointment->doctor;
        $scheduledAt = Carbon::parse($appointment->scheduled_at)->setTimezone($this->calendar->timezone($clinicId));

        if ($patient !== null && $doctor !== null) {
            $message = "Janji temu Anda telah dikonfirmasi!\n"
                ."Dokter: {$doctor->name}\n"
                ."Tanggal: {$scheduledAt->format('d M Y H:i')}\n"
                .'Harap datang 10 menit lebih awal.';

            $this->notificationService->sendWa(
                $clinicId,
                $patient->phone,
                'appointment_confirmed',
                $message,
                (string) $appointment->id
            );
        }

        // Schedule H-1 reminder job
        $reminderAt = $scheduledAt->copy()->subDay();

        if ($reminderAt->isFuture()) {
            SendAppointmentReminderJob::dispatch($appointment->id)
                ->delay($reminderAt);
        }

        return $appointment;
    }
}
