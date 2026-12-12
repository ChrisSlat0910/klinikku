<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Appointment\BookAppointmentRequest;
use App\Http\Requests\Appointment\GetSlotsRequest;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Services\AppointmentService;
use App\Services\ClinicCalendar;
use App\Services\QueueService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AppointmentController extends BaseController
{
    public function __construct(private AppointmentService $appointmentService, private ClinicCalendar $calendar) {}

    public function slots(GetSlotsRequest $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $validated = $request->validated();

        $slots = $this->appointmentService->getAvailableSlots(
            $clinicId,
            (int) $validated['doctor_id'],
            $validated['date']
        );

        return $this->success($slots);
    }

    public function index(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');

        $query = Appointment::where('clinic_id', $clinicId);

        if ($request->has('doctor_id')) {
            $query->where('doctor_id', $request->doctor_id);
        }

        if ($request->has('date')) {
            $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
            $day = CarbonImmutable::parse($date, $this->calendar->timezone($clinicId))->startOfDay();
            $query->where('scheduled_at', '>=', $day->utc())->where('scheduled_at', '<', $day->addDay()->utc());
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $appointments = $query->with(['patient', 'doctor'])
            ->orderBy('scheduled_at')
            ->paginate(20);

        return $this->paginated($appointments->items(), [
            'page' => $appointments->currentPage(),
            'per_page' => $appointments->perPage(),
            'total' => $appointments->total(),
            'last_page' => $appointments->lastPage(),
        ]);
    }

    public function store(BookAppointmentRequest $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $validated = $request->validated();

        try {
            $appointment = $this->appointmentService->book($clinicId, $validated);

            return $this->success($appointment, 201);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'SLOT_NO_LONGER_AVAILABLE') {
                return $this->error('SLOT_NO_LONGER_AVAILABLE', 'This slot has just been booked. Please choose another time.', 409);
            }

            throw $e;
        }
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $validated = $request->validate(['reason' => ['sometimes', 'required', 'string', 'max:500']]);
        try {
            $appointment = DB::transaction(function () use ($clinicId, $id, $validated): Appointment {
                Clinic::query()->lockForUpdate()->findOrFail($clinicId);
                $locked = Appointment::where('clinic_id', $clinicId)->lockForUpdate()->findOrFail($id);
                if ($locked->status !== 'confirmed' || $locked->queue_item_id !== null) {
                    throw new ConflictHttpException('Only confirmed appointments that have not checked in can be cancelled.');
                }
                $locked->update(['status' => 'cancelled', 'cancellation_reason' => $validated['reason'] ?? 'Cancelled by staff.']);

                return $locked;
            }, 3);
        } catch (ModelNotFoundException) {
            return $this->notFound('Appointment not found.');
        } catch (ConflictHttpException $error) {
            return $this->error('CONFLICT', $error->getMessage(), 409);
        }

        return $this->success($appointment);
    }

    public function checkIn(int $id, QueueService $queue): JsonResponse
    {
        [$visit, $created] = $queue->checkInAppointment((int) app('clinic_id'), $id);

        return $this->success(['visit' => $visit->load(['doctor', 'room'])], $created ? 201 : 200);
    }
}
