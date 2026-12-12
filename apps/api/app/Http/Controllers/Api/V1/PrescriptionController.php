<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Rme\CreatePrescriptionRequest;
use App\Models\Drug;
use App\Models\MedicalRecord;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PrescriptionController extends BaseController
{
    public function records(Request $request): JsonResponse
    {
        $doctor = $request->user();
        if (! $doctor instanceof User) {
            return $this->forbidden();
        }

        $criteria = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $records = MedicalRecord::query()->where('clinic_id', $doctor->clinic_id)->where('doctor_id', $doctor->id)
            ->with('patient:id,name');
        if (isset($criteria['search'])) {
            $records->whereHas('patient', fn ($patient) => $patient->whereLike('name', '%'.$criteria['search'].'%'));
        }

        $page = $records->latest('created_at')->orderByDesc('id')->paginate(20, ['id', 'patient_id', 'created_at']);

        return $this->paginated($page->items(), [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(),
            'total' => $page->total(), 'last_page' => $page->lastPage(),
        ]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $criteria = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $query = Drug::where('clinic_id', app('clinic_id'))->where('is_active', true);
        if (isset($criteria['search'])) {
            $term = '%'.$criteria['search'].'%';
            $query->where(fn ($query) => $query->whereLike('name', $term)->orWhereLike('generic_name', $term)
                ->orWhereLike('category', $term)->orWhereLike('strength', $term)->orWhereLike('dosage_form', $term)->orWhereLike('kfa_code', $term));
        }

        $page = $query->orderBy('category')->orderBy('name')->orderBy('id')->paginate(25, [
            'id', 'name', 'generic_name', 'unit', 'stock', 'category', 'strength', 'dosage_form', 'kfa_code',
        ]);

        return $this->paginated($page->items(), [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(),
            'total' => $page->total(), 'last_page' => $page->lastPage(),
        ]);
    }

    public function store(CreatePrescriptionRequest $request, int $id): JsonResponse
    {
        $doctor = $request->user();
        if (! $doctor instanceof User) {
            return $this->forbidden();
        }

        $record = MedicalRecord::where('clinic_id', $doctor->clinic_id)->find($id);
        if ($record === null) {
            return $this->notFound('Medical record not found.');
        }

        $data = $request->validated();
        $prescription = DB::transaction(function () use ($record, $doctor, $data): Prescription {
            $drugIds = array_column($data['items'], 'drug_id');
            $drugs = Drug::where('clinic_id', $record->clinic_id)
                ->where('is_active', true)
                ->whereIn('id', $drugIds)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $prescription = Prescription::create([
                'clinic_id' => $record->clinic_id,
                'medical_record_id' => $record->id,
                'patient_id' => $record->patient_id,
                'doctor_id' => $doctor->id,
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                if (isset($item['drug_id'])) {
                    $drug = $drugs->get($item['drug_id']);
                    if ($drug === null) {
                        throw ValidationException::withMessages(['items' => 'One or more drugs are no longer available.']);
                    }

                    $label = collect([$drug->name, $drug->strength, $drug->dosage_form])->filter()->implode(' · ');
                    $item['drug_name'] = Str::limit($label, 255, '');
                }
                $prescription->items()->create($item);
            }

            return $prescription->load('items');
        }, 3);

        return $this->success($prescription, 201);
    }
}
