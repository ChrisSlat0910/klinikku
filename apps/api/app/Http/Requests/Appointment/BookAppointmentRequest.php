<?php

namespace App\Http\Requests\Appointment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'doctor_id' => ['required', Rule::exists('users', 'id')->where('clinic_id', app('clinic_id'))],
            'patient_id' => ['required', Rule::exists('patients', 'id')->where('clinic_id', app('clinic_id'))],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
