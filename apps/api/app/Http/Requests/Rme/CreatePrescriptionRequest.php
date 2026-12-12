<?php

namespace App\Http\Requests\Rme;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePrescriptionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:25'],
            'items.*' => ['required', 'array:drug_id,drug_name,dosage,frequency,duration_days,quantity,instructions'],
            'items.*.drug_name' => ['required_without:items.*.drug_id', 'prohibits:items.*.drug_id', 'string', 'max:255'],
            'items.*.drug_id' => ['sometimes', 'required', 'integer', 'distinct', Rule::exists('drugs', 'id')
                ->where('clinic_id', app('clinic_id'))->where('is_active', true)],
            'items.*.dosage' => ['required', 'string', 'max:255'],
            'items.*.frequency' => ['required', 'string', 'max:255'],
            'items.*.duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
