<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Pharmacy\AdjustStockRequest;
use App\Http\Requests\Pharmacy\CreateDrugRequest;
use App\Http\Requests\Pharmacy\DispensePrescriptionRequest;
use App\Models\Drug;
use App\Models\Prescription;
use App\Models\User;
use App\Services\ClinicCalendar;
use App\Services\PharmacyService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PharmacyController extends BaseController
{
    public function __construct(private PharmacyService $pharmacyService, private ClinicCalendar $calendar) {}

    public function prescriptions(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');

        $user = $request->user();
        if (! $user instanceof User) {
            return $this->forbidden();
        }

        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['all', 'active', 'pending', 'preparing', 'ready', 'dispensed', 'cancelled'])],
            'search' => ['nullable', 'string', 'max:100'],
            'drug' => ['nullable', 'string', 'max:100'],
            'doctor' => ['nullable', 'string', 'max:100'],
            'date_field' => ['sometimes', Rule::in(['created_at', 'dispensed_at'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('date_from') ? ['after_or_equal:date_from'] : [])],
        ]);
        $query = $this->visiblePrescriptions($user, $clinicId)->with(['patient:id,name', 'doctor:id,name', 'items']);

        $status = $filters['status'] ?? 'active';
        if ($status === 'active') {
            $query->whereIn('status', ['pending', 'preparing', 'ready']);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($search = trim($filters['search'] ?? '')) {
            $query->where(function (Builder $matches) use ($search): void {
                $value = '%'.$search.'%';
                $matches->whereHas('patient', fn (Builder $patient) => $patient->whereLike('name', $value))
                    ->orWhereHas('doctor', fn (Builder $doctor) => $doctor->whereLike('name', $value))
                    ->orWhereHas('items', fn (Builder $items) => $items->whereLike('drug_name', $value));
                if (preg_match('/^(?:#|RX-)?(\d+)$/i', $search, $number)) {
                    $matches->orWhere('id', (int) $number[1]);
                }
            });
        }
        if ($drug = trim($filters['drug'] ?? '')) {
            $query->whereHas('items', fn (Builder $items) => $items->whereLike('drug_name', '%'.$drug.'%'));
        }
        if ($doctor = trim($filters['doctor'] ?? '')) {
            $query->whereHas('doctor', fn (Builder $staff) => $staff->whereLike('name', '%'.$doctor.'%'));
        }

        $dateField = $filters['date_field'] ?? 'created_at';
        if ($dateField === 'dispensed_at') {
            $query->whereNotNull('dispensed_at');
        }
        if (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
            $zone = $this->calendar->timezone($clinicId);
            if (! empty($filters['date_from'])) {
                $query->where($dateField, '>=', CarbonImmutable::parse($filters['date_from'], $zone)->startOfDay()->utc());
            }
            if (! empty($filters['date_to'])) {
                $query->where($dateField, '<', CarbonImmutable::parse($filters['date_to'], $zone)->startOfDay()->addDay()->utc());
            }
        }

        $prescriptions = $query->orderByDesc($dateField)->orderByDesc('id')->paginate(20);

        return $this->paginated($prescriptions->items(), [
            'page' => $prescriptions->currentPage(),
            'per_page' => $prescriptions->perPage(),
            'total' => $prescriptions->total(),
            'last_page' => $prescriptions->lastPage(),
        ]);
    }

    public function dispense(DispensePrescriptionRequest $request, int $id): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $user = $request->user();

        if (! $user instanceof User) {
            return $this->error('UNAUTHENTICATED', 'Not authenticated.', 401);
        }

        $prescription = $this->visiblePrescriptions($user, $clinicId)
            ->with('items')
            ->find($id);

        if (! $prescription instanceof Prescription) {
            return $this->notFound('Prescription not found.');
        }

        try {
            $prescription = $this->pharmacyService->dispense($prescription, $user);

            return $this->success($prescription);
        } catch (\RuntimeException $e) {
            $message = $e->getMessage();
            if ($message === 'ALREADY_DISPENSED') {
                return $this->error('CONFLICT', 'Prescription already dispensed.', 409);
            }

            if (str_starts_with($message, 'INSUFFICIENT_STOCK:')) {
                $drugName = str_replace('INSUFFICIENT_STOCK:', '', $message);

                return $this->error('INSUFFICIENT_STOCK', "Insufficient stock for: {$drugName}", 409);
            }

            throw $e;
        }
    }

    /** @return Builder<Prescription> */
    private function visiblePrescriptions(User $user, int $clinicId): Builder
    {
        return Prescription::where('clinic_id', $clinicId)
            ->when($user->hasAnyRole(['dokter', 'dokter_pj']), fn (Builder $query) => $query->where('doctor_id', $user->id));
    }

    public function drugs(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');

        $query = Drug::where('clinic_id', $clinicId);

        if ($request->boolean('low_stock')) {
            $query->whereColumn('stock', '<=', 'min_stock');
        }

        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;
        if ($search !== null) {
            $value = '%'.trim($search).'%';
            $query->where(fn (Builder $drugs) => $drugs->whereLike('name', $value)
                ->orWhereLike('generic_name', $value)
                ->orWhereLike('category', $value)
                ->orWhereLike('dosage_form', $value)
                ->orWhereLike('strength', $value)
                ->orWhereLike('kfa_code', $value));
        }

        $drugs = $query->orderBy('name')->paginate(50);

        return $this->paginated($drugs->items(), [
            'page' => $drugs->currentPage(),
            'per_page' => $drugs->perPage(),
            'total' => $drugs->total(),
            'last_page' => $drugs->lastPage(),
        ]);
    }

    public function createDrug(CreateDrugRequest $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $validated = $request->validated();

        $drug = Drug::create([
            'clinic_id' => $clinicId,
            'name' => $validated['name'],
            'generic_name' => $validated['generic_name'] ?? null,
            'category' => $validated['category'] ?? null,
            'dosage_form' => $validated['dosage_form'] ?? null,
            'strength' => $validated['strength'] ?? null,
            'kfa_code' => $validated['kfa_code'] ?? null,
            'unit' => $validated['unit'],
            'stock' => (int) $validated['stock'],
            'min_stock' => (int) $validated['min_stock'],
            'price' => (float) $validated['price'],
            'is_active' => true,
        ]);

        return $this->success($drug, 201);
    }

    public function updateCatalog(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(CreateDrugRequest::catalogRules());
        $drug = Drug::where('clinic_id', (int) app('clinic_id'))->find($id);

        if (! $drug instanceof Drug) {
            return $this->error('DRUG_NOT_FOUND', 'Drug not found.', 404);
        }

        $drug->update($validated);

        return $this->success($drug);
    }

    public function adjustStock(AdjustStockRequest $request, int $id): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $user = $request->user();

        if (! $user instanceof User) {
            return $this->error('UNAUTHENTICATED', 'Not authenticated.', 401);
        }

        $drug = Drug::where('clinic_id', $clinicId)->find($id);

        if (! $drug instanceof Drug) {
            return $this->notFound('Drug not found.');
        }

        $validated = $request->validated();

        try {
            $drug = $this->pharmacyService->adjustStock(
                $drug,
                $user,
                $validated['type'],
                (int) $validated['quantity'],
                $validated['notes'] ?? null
            );

            return $this->success($drug);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'INSUFFICIENT_STOCK') {
                return $this->error('INSUFFICIENT_STOCK', 'Stock cannot go below zero.', 409);
            }

            throw $e;
        }
    }
}
