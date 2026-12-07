<?php

namespace App\Http\Requests\Lab;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateLabOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'medical_record_id' => ['required', 'integer', Rule::exists('medical_records', 'id')
                ->where('clinic_id', app('clinic_id'))
                ->where('patient_id', filter_var($this->input('patient_id'), FILTER_VALIDATE_INT) ?: 0)],
            'patient_id' => ['required', Rule::exists('patients', 'id')->where('clinic_id', app('clinic_id'))],
            'tests_requested' => ['required', 'array', 'min:1'],
            'tests_requested.*' => ['required', 'string'],
            'clinical_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
