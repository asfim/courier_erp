<?php

namespace App\Modules\Integration\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParcelApiResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tracking_number' => $this->tracking_number,
            'invoice_number' => $this->invoice_number,
            'booking_source' => $this->booking_source,
            'booking_type' => $this->booking_type,
            'payment_type' => $this->payment_type,
            'current_status' => $this->current_status,
            'receiver' => [
                'name' => $this->receiver_name,
                'phone' => $this->receiver_phone,
                'address' => $this->receiver_address,
            ],
            'weight_kg' => $this->weight_kg,
            'cod_amount' => $this->cod_amount,
            'charges' => $this->whenLoaded('charge', fn () => [
                'pricing_zone' => $this->charge->pricing_zone,
                'delivery_charge' => $this->charge->delivery_charge,
                'extra_weight_charge' => $this->charge->extra_weight_charge,
                'cod_charge' => $this->charge->cod_charge,
                'discount_amount' => $this->charge->discount_amount,
                'total_charge' => $this->charge->total_charge,
                'merchant_net_payable' => $this->charge->merchant_net_payable,
            ]),
            'timeline' => $this->whenLoaded('statusHistories', fn () => $this->statusHistories->map(fn ($h) => [
                'status' => $h->new_status,
                'remarks' => $h->remarks,
                'timestamp' => optional($h->created_at)->toIso8601String(),
            ])),
            'created_at' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
