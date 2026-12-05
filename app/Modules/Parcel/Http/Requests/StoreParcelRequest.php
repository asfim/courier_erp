<?php

namespace App\Modules\Parcel\Http\Requests;

use App\Modules\Parcel\Models\Parcel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreParcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('parcels.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'origin_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'destination_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'merchant_id' => ['nullable', 'integer', 'exists:merchants,id'],
            'invoice_number' => ['nullable', 'string', 'max:80'],
            'parcel_category' => ['required', Rule::in(array_keys(Parcel::CATEGORIES))],
            'booking_type' => ['required', Rule::in(array_keys(Parcel::BOOKING_TYPES))],
            'payment_type' => ['required', Rule::in(array_keys(Parcel::PAYMENT_TYPES))],
            'sender_name' => ['required', 'string', 'max:150'],
            'sender_phone' => ['required', 'string', 'max:30'],
            'sender_alt_phone' => ['nullable', 'string', 'max:30'],
            'sender_address' => ['required', 'string', 'max:1000'],
            'sender_division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'sender_district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'sender_upazila_id' => ['nullable', 'integer', 'exists:upazilas,id'],
            'sender_area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'receiver_name' => ['required', 'string', 'max:150'],
            'receiver_phone' => ['required', 'string', 'max:30'],
            'receiver_alt_phone' => ['nullable', 'string', 'max:30'],
            'receiver_address' => ['required', 'string', 'max:1000'],
            'receiver_division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'receiver_district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'receiver_upazila_id' => ['nullable', 'integer', 'exists:upazilas,id'],
            'receiver_area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'receiver_landmark' => ['nullable', 'string', 'max:180'],
            'product_description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'weight_kg' => ['required', 'numeric', 'min:0.1', 'max:5000'],
            'product_value' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'cod_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'prepaid_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'pricing_zone' => ['nullable', 'string', Rule::in(['inside_city', 'sub_city', 'sub_urban', 'outside_city', 'remote', 'nationwide'])],
            'delivery_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'extra_weight_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'cod_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'fragile_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'express_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'packaging_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'insurance_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'remote_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'surcharges_total' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'total_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'merchant_net_payable' => ['nullable', 'numeric', 'min:-99999999', 'max:99999999'],
            'charge_form_mode' => ['nullable', 'boolean'],
            'manual_charge_fields' => ['nullable', 'string', 'max:500'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'packaging_required' => ['nullable', 'boolean'],
            'insurance_required' => ['nullable', 'boolean'],
            'is_fragile' => ['nullable', 'boolean'],
            'special_instructions' => ['nullable', 'string', 'max:1000'],
            'scheduled_delivery_date' => ['nullable', 'date'],
            'parcel_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'original_parcel_id' => ['nullable', 'integer', 'exists:parcels,id'],
        ];
    }
}
