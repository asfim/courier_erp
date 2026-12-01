<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'employee_code' => ['nullable', 'string', 'max:40'],
            'user_type' => ['required', Rule::in(['super_admin', 'staff', 'merchant', 'customer', 'franchise'])],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'primary_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'exists:branches,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
            'onboarding_mode' => ['required', Rule::in(['invite', 'password'])],
            'password' => ['nullable', 'required_if:onboarding_mode,password', 'confirmed', Password::min(8)->letters()->numbers()],
            'force_password_change' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
        ];
    }
}
