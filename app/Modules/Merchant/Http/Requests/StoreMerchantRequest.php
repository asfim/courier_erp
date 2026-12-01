<?php

namespace App\Modules\Merchant\Http\Requests;

use App\Modules\Merchant\Models\Merchant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMerchantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('merchants.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'assigned_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'business_name' => ['required', 'string', 'max:180'],
            'owner_name' => ['required', 'string', 'max:150'],
            'business_type' => ['required', Rule::in(array_keys(Merchant::BUSINESS_TYPES))],
            'phone' => ['required', 'string', 'max:30'],
            'alternative_phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['required', 'string', 'max:1000'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'upazila_id' => ['nullable', 'integer', 'exists:upazilas,id'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['nullable', 'string', 'max:64'],
            'routing_number' => ['nullable', 'string', 'max:40'],
            'mobile_banking_provider' => ['required', Rule::in(['none', 'bkash', 'nagad', 'rocket'])],
            'mobile_banking_number' => ['nullable', 'string', 'max:30'],
            'settlement_cycle' => ['required', Rule::in(array_keys(Merchant::SETTLEMENT_CYCLES))],
            'cod_charge_percent' => ['required', 'numeric', 'min:0', 'max:25'],
            'return_charge_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'default_inside_city_charge' => ['nullable', 'numeric', 'min:0', 'max:50000'],
            'nid_number' => ['nullable', 'string', 'max:60'],
            'trade_license_number' => ['nullable', 'string', 'max:80'],
            'nid_document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
            'trade_license' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
            'create_portal_user' => ['nullable', 'boolean'],
            'portal_password' => ['nullable', 'required_if:create_portal_user,1', 'string', 'min:8'],
        ];
    }
}
