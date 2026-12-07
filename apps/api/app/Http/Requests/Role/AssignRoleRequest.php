<?php

namespace App\Http\Requests\Role;

use App\Services\ClinicRoles;
use Illuminate\Foundation\Http\FormRequest;

class AssignRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', ClinicRoles::assignableRule((int) app('clinic_id'))],
            'permissions' => ['nullable', 'array'],
            'permissions.*.name' => ['required_with:permissions', 'string', 'distinct', 'exists:permissions,name'],
            'permissions.*.granted' => ['required_with:permissions', 'boolean'],
        ];
    }
}
