<?php

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Organization\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('branches.edit') ?? false;
    }

    public function rules(): array
    {
        $branch = $this->route('branch');
        $companyId = (int) ($this->input('company_id') ?: $branch?->company_id);

        return [
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'name' => ['required', 'string', 'max:180'],
            'code' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique('branches', 'code')->where('company_id', $companyId)->ignore($branch?->id),
            ],
            'branch_type' => ['required', Rule::in(array_keys(Branch::TYPES))],
            'manager_id' => ['nullable', 'integer', 'exists:users,id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'alternative_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'division' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'upazila' => ['nullable', 'string', 'max:80'],
            'area' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'opening_date' => ['nullable', 'date'],
            'operating_status' => ['required', Rule::in(array_keys(Branch::OPERATING_STATUSES))],
            'is_head_office' => ['nullable', 'boolean'],
        ];
    }
}
