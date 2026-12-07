<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Clinic;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientController extends BaseController
{
    private const DIRECTORY_FIELDS = ['id', 'name', 'phone', 'nik', 'dob', 'gender'];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $query = Patient::where('clinic_id', app('clinic_id'))->select(self::DIRECTORY_FIELDS);
        if (isset($validated['search'])) {
            $term = $validated['search'];
            $query->where(function ($query) use ($term): void {
                $query->where('name', 'like', '%'.$term.'%')->orWhere('nik', $term)->orWhere('phone', $term);
            });
        }

        $page = $query->orderBy('name')->orderBy('id')->paginate(20);

        return $this->paginated($page->items(), [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate(['nik' => ['required', 'string', 'regex:/^[0-9]{16}$/']]);
        $patient = Patient::where('clinic_id', app('clinic_id'))->where('nik', $validated['nik'])->first(self::DIRECTORY_FIELDS);

        return $patient === null ? $this->notFound('Patient not found.') : $this->success($patient);
    }

    public function show(int $id): JsonResponse
    {
        $patient = Patient::where('clinic_id', app('clinic_id'))->find($id, self::DIRECTORY_FIELDS);

        return $patient === null ? $this->notFound('Patient not found.') : $this->success($patient);
    }

    public function store(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'nik' => ['nullable', 'string', 'regex:/^[0-9]{16}$/'],
            'dob' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'gender' => ['nullable', 'in:M,F'],
        ]);

        $patient = DB::transaction(function () use ($clinicId, $validated): ?Patient {
            Clinic::query()->lockForUpdate()->findOrFail($clinicId);
            if (isset($validated['nik']) && Patient::where('clinic_id', $clinicId)->where('nik', $validated['nik'])->exists()) {
                return null;
            }

            return Patient::create(['clinic_id' => $clinicId, ...$validated]);
        }, 3);

        return $patient === null
            ? $this->error('PATIENT_EXISTS', 'A patient with this NIK already exists in the clinic.', 409)
            : $this->success($patient->only(self::DIRECTORY_FIELDS), 201);
    }
}
