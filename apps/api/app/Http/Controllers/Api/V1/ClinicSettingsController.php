<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\QueueItem;
use App\Services\ClinicCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ClinicSettingsController extends BaseController
{
    private const PROFILE = ['id', 'name', 'clinic_type', 'phone', 'address', 'timezone'];

    public function show(): JsonResponse
    {
        return $this->success(Clinic::findOrFail(app('clinic_id'), self::PROFILE));
    }

    public function update(Request $request, ClinicCalendar $calendar): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'timezone' => ['sometimes', 'required', 'timezone', 'max:64'],
            'clinic_id' => ['prohibited'],
            'clinic_type' => ['prohibited'],
            'feature_flags' => ['prohibited'],
            'wa_token' => ['prohibited'],
        ]);
        $clinicId = (int) app('clinic_id');

        $clinic = DB::transaction(function () use ($clinicId, $calendar, $validated): Clinic {
            $clinic = Clinic::query()->lockForUpdate()->findOrFail($clinicId);
            if (isset($validated['timezone']) && $validated['timezone'] !== $clinic->timezone) {
                $today = $calendar->today($clinicId);
                $newToday = CarbonImmutable::now($validated['timezone'])->startOfDay();
                $activeQueue = QueueItem::where('clinic_id', $clinicId)
                    ->whereIn('queue_date', [$today->toDateString(), $newToday->toDateString()])
                    ->whereIn('status', QueueItem::OPEN_STATUSES)->exists();
                $bookings = Appointment::where('clinic_id', $clinicId)->where('status', 'confirmed')
                    ->where('scheduled_at', '>=', $today->min($newToday)->utc())->exists();
                if ($activeQueue || $bookings) {
                    throw new ConflictHttpException('Close active visits and resolve current or future bookings before changing the timezone.');
                }
            }
            $clinic->update($validated);

            return $clinic;
        }, 3);

        return $this->success($clinic->only(self::PROFILE));
    }
}
