<?php

namespace App\Http\Requests\Queue;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterQueueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<string>> */
    public function rules(): array
    {
        return [
            'doctor_id' => ['required', Rule::exists('users', 'id')->where('clinic_id', app('clinic_id'))],
            'patient_id' => ['nullable', Rule::exists('patients', 'id')->where('clinic_id', app('clinic_id'))],
            'patient_name' => ['required_without:patient_id', 'string', 'max:255'],
            'patient_phone' => ['required_without:patient_id', 'string', 'max:20'],
            'chief_complaint' => ['required', 'string', 'max:500'],
        ];
    }
}
