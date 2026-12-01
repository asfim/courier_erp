<?php

namespace App\Modules\Parcel\Services;

use App\Modules\Location\Models\Area;
use App\Modules\Merchant\Models\Merchant;
use App\Support\Money\Money;

class ChargeEstimatorService
{
    /**
     * Compute a deterministic booking-time pricing snapshot using exact decimal arithmetic.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function calculate(array $input, ?Merchant $merchant = null): array
    {
        $weight = max(0.1, (float) ($input['weight_kg'] ?? 1.0));
        $ceilWeight = (int) ceil($weight);
        $baseWeight = '1.000';
        $extraWeight = max(0, $ceilWeight - 1);

        $receiverArea = ! empty($input['receiver_area_id'])
            ? Area::query()->with('deliveryZone')->find((int) $input['receiver_area_id'])
            : null;

        $zoneType = 'inside_city';
        $baseRate = '60.00';
        $extraKgRate = '15.00';

        if ($receiverArea?->is_remote) {
            $zoneType = 'remote';
            $baseRate = '150.00';
            $extraKgRate = '35.00';
        } elseif ($receiverArea?->deliveryZone) {
            $zone = $receiverArea->deliveryZone;
            $zoneType = $zone->zone_type;
            $baseRate = Money::normalize($zone->base_charge_1kg);
            $extraKgRate = Money::normalize($zone->extra_kg_charge);
        } elseif (! empty($input['sender_district_id']) && ! empty($input['receiver_district_id']) && (int) $input['sender_district_id'] !== (int) $input['receiver_district_id']) {
            $zoneType = 'outside_city';
            $baseRate = '120.00';
            $extraKgRate = '25.00';
        }

        if ($zoneType === 'inside_city' && $merchant && $merchant->default_inside_city_charge !== null) {
            $baseRate = Money::normalize($merchant->default_inside_city_charge);
        }

        $extraWeightCharge = Money::mul((string) $extraWeight, $extraKgRate);

        $codAmount = Money::normalize($input['cod_amount'] ?? 0);
        $paymentType = (string) ($input['payment_type'] ?? 'cod');
        $codPercent = $merchant ? (float) $merchant->cod_charge_percent : 1.0;

        $codCharge = '0.00';
        if ($paymentType === 'cod' && Money::compare($codAmount, '0.00') > 0 && $codPercent > 0) {
            $codCharge = Money::div(Money::mul($codAmount, (string) $codPercent), '100.00');
        }

        $isFragile = ! empty($input['is_fragile']) || (($input['parcel_category'] ?? '') === 'fragile');
        $fragileCharge = $isFragile ? '20.00' : '0.00';

        $bookingType = (string) ($input['booking_type'] ?? 'regular');
        $expressCharge = match ($bookingType) {
            'same_day' => '50.00',
            'express' => '30.00',
            'next_day' => '20.00',
            default => '0.00',
        };

        $remoteCharge = $zoneType === 'remote' ? '30.00' : '0.00';
        $packagingCharge = '0.00';
        $insuranceCharge = '0.00';
        $discountAmount = Money::normalize($input['discount_amount'] ?? 0);

        $gross = Money::add(
            Money::add($baseRate, $extraWeightCharge),
            Money::add(Money::add($codCharge, $fragileCharge), Money::add($expressCharge, $remoteCharge))
        );
        $totalCharge = Money::sub($gross, $discountAmount);
        if (Money::compare($totalCharge, '0.00') < 0) {
            $totalCharge = '0.00';
        }

        $merchantNetPayable = $paymentType === 'cod'
            ? Money::sub($codAmount, $totalCharge)
            : '0.00';

        return [
            'pricing_zone' => $zoneType,
            'base_weight_kg' => $baseWeight,
            'extra_weight_kg' => number_format((float) $extraWeight, 3, '.', ''),
            'delivery_charge' => $baseRate,
            'extra_weight_charge' => $extraWeightCharge,
            'cod_charge' => $codCharge,
            'fragile_charge' => $fragileCharge,
            'express_charge' => $expressCharge,
            'packaging_charge' => $packagingCharge,
            'insurance_charge' => $insuranceCharge,
            'remote_charge' => $remoteCharge,
            'discount_amount' => $discountAmount,
            'total_charge' => $totalCharge,
            'merchant_net_payable' => $merchantNetPayable,
            'pricing_snapshot_json' => [
                'captured_at' => now()->toIso8601String(),
                'zone_type' => $zoneType,
                'base_rate_1kg' => $baseRate,
                'extra_kg_rate' => $extraKgRate,
                'billed_weight_kg' => $ceilWeight,
                'cod_percent' => number_format($codPercent, 2, '.', ''),
                'booking_type' => $bookingType,
                'payment_type' => $paymentType,
                'merchant_id' => $merchant?->id,
            ],
        ];
    }
}
