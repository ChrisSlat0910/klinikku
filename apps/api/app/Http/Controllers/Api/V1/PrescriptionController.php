<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Rme\CreatePrescriptionRequest;
use App\Models\Drug;
use App\Models\MedicalRecord;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PrescriptionController extends BaseController
{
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
            $drugs = Drug::where('clinic_id', $record->clinic_id)
                ->where('is_active', true)
                ->whereIn('id', array_column($data['items'], 'drug_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($drugs->count() !== count($data['items'])) {
                throw ValidationException::withMessages(['items' => 'One or more drugs are no longer available.']);
            }

            $prescription = Prescription::create([
                'clinic_id' => $record->clinic_id,
                'medical_record_id' => $record->id,
                'patient_id' => $record->patient_id,
                'doctor_id' => $doctor->id,
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $prescription->items()->create([...$item, 'drug_name' => $drugs->get($item['drug_id'])?->name]);
            }

            return $prescription->load('items');
        }, 3);

        return $this->success($prescription, 201);
    }
}
