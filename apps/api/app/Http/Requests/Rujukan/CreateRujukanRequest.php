<?php

namespace App\Http\Requests\Rujukan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateRujukanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'medical_record_id' => ['required', Rule::exists('medical_records', 'id')->where('clinic_id', app('clinic_id'))],
            'patient_id' => ['required', Rule::exists('patients', 'id')->where('clinic_id', app('clinic_id'))],
            'destination_facility' => ['required', 'string', 'max:255'],
            'destination_specialty' => ['required', 'string', 'max:255'],
            'urgency' => ['required', 'in:routine,urgent,emergency'],
            'reason' => ['required', 'string', 'max:2000'],
            'summary' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
