<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\QueueItem;
use App\Services\ClinicCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ConsultationRoomController extends BaseController
{
    public function __construct(private ClinicCalendar $calendar) {}

    public function index(): JsonResponse
    {
        return $this->listRooms(false);
    }

    public function available(): JsonResponse
    {
        return $this->listRooms(true);
    }

    private function listRooms(bool $activeOnly): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $day = $this->calendar->today($clinicId)->toDateString();
        $rooms = ConsultationRoom::where('clinic_id', $clinicId)
            ->when($activeOnly, fn (Builder $query) => $query->where('is_active', true))
            ->withExists(['visits as occupied' => fn (Builder $query) => $query
                ->where('queue_items.clinic_id', $clinicId)->whereDate('queue_date', $day)
                ->whereIn('status', QueueItem::OPEN_STATUSES)])
            ->orderBy('name')->get();

        return $this->success($rooms);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->save($request, $id);
    }

    private function save(Request $request, ?int $id = null): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $room = DB::transaction(function () use ($request, $id, $clinicId): ConsultationRoom {
            Clinic::query()->lockForUpdate()->findOrFail($clinicId);
            $room = $id === null ? new ConsultationRoom(['clinic_id' => $clinicId])
                : ConsultationRoom::where('clinic_id', $clinicId)->findOrFail($id);
            $uniqueName = Rule::unique('consultation_rooms', 'name')->where('clinic_id', $clinicId);
            if ($id !== null) {
                $uniqueName->ignore($room);
            }
            $validated = $request->validate([
                'name' => [$id === null ? 'required' : 'sometimes', 'required', 'string', 'max:100', $uniqueName],
                'is_active' => ['sometimes', 'required', 'boolean'],
                'clinic_id' => ['prohibited'],
            ]);
            if ($request->has('is_active')) {
                $validated['is_active'] = $request->boolean('is_active');
            }
            if (($validated['is_active'] ?? null) === false && $room->exists
                && $room->visits()->where('clinic_id', $clinicId)
                    ->whereDate('queue_date', $this->calendar->today($clinicId)->toDateString())
                    ->whereIn('status', QueueItem::OPEN_STATUSES)->exists()) {
                throw new ConflictHttpException('A room assigned to an open visit cannot be deactivated.');
            }
            $room->fill($validated)->save();

            return $room->refresh();
        }, 3);

        return $this->success($room, $id === null ? 201 : 200);
    }
}
