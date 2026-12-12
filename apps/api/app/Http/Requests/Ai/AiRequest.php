<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class AiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'task' => ['required', 'in:reminder-draft,daily-report'],
            'context' => ['nullable', 'array:scheduled_at,total_patients,completed_queues,revenue'],
            'context.scheduled_at' => ['nullable', 'date_format:Y-m-d H:i'],
            'context.total_patients' => ['nullable', 'integer', 'min:0'],
            'context.completed_queues' => ['nullable', 'integer', 'min:0'],
            'context.revenue' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
