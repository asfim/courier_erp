<?php

namespace App\Modules\Pricing\Services;

use App\Modules\Location\Models\Area;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Pricing\Models\MerchantPricing;
use App\Modules\Pricing\Models\PricingRule;
use App\Modules\Pricing\Models\PromoCode;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Schema;

class DynamicPricingService
{
    /**
     * Resolve full booking-time pricing using zones, weighted rate rules, merchant overrides, surcharges, and promo codes.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function calculate(array $input, ?Merchant $merchant = null): array
    {
        $weight = max(0.1, (float) ($input['weight_kg'] ?? 1.0));
        $ceilWeight = (int) ceil($weight);
        $paymentType = (string) ($input['payment_type'] ?? 'cod');
        $bookingType = (string) ($input['booking_type'] ?? 'regular');
        $parcelCategory = (string) ($input['parcel_category'] ?? 'regular');
        $codAmount = Money::normalize($input['cod_amount'] ?? 0);
        $productValue = Money::normalize($input['product_value'] ?? 0);
        $isFragile = ! empty($input['is_fragile']) || $parcelCategory === 'fragile';
        $packagingRequired = ! empty($input['packaging_required']);
        $insuranceRequired = ! empty($input['insurance_required']);

        $receiverArea = ! empty($input['receiver_area_id'])
            ? Area::query()->with('deliveryZone')->find((int) $input['receiver_area_id'])
            : null;

        $companyId = ! empty($input['company_id'])
            ? (int) $input['company_id']
            : ($merchant?->company_id ?? $receiverArea?->deliveryZone?->company_id);
        $originBranchId = ! empty($input['origin_branch_id']) ? (int) $input['origin_branch_id'] : null;

        $allowedZones = ['inside_city', 'sub_city', 'sub_urban', 'outside_city', 'remote', 'nationwide'];
        $requestedZone = ! empty($input['zone_type']) && in_array($input['zone_type'], $allowedZones, true)
            ? (string) $input['zone_type']
            : null;

        $zoneType = 'inside_city';
        $baseRate = '60.00';
        $extraKgRate = '15.00';

        if (! empty($input['force_zone']) && $requestedZone !== null) {
            $zoneType = $requestedZone;
            [$baseRate, $extraKgRate] = $this->defaultRatesForZone($zoneType);
        } elseif ($receiverArea?->is_remote) {
            $zoneType = 'remote';
            $baseRate = '150.00';
            $extraKgRate = '35.00';
        } elseif ($receiverArea?->deliveryZone) {
            $zone = $receiverArea->deliveryZone;
            $zoneType = $zone->zone_type;
            $baseRate = Money::normalize($zone->base_charge_1kg);
            $extraKgRate = Money::normalize($zone->extra_kg_charge);
        } elseif (
            ! empty($input['sender_district_id'])
            && ! empty($input['receiver_district_id'])
            && (int) $input['sender_district_id'] !== (int) $input['receiver_district_id']
        ) {
            $zoneType = 'outside_city';
            $baseRate = '120.00';
            $extraKgRate = '25.00';
        } elseif ($requestedZone !== null) {
            $zoneType = $requestedZone;
            [$baseRate, $extraKgRate] = $this->defaultRatesForZone($zoneType);
        }

        $pricingRule = $this->resolvePricingRule(
            $companyId ? (int) $companyId : null,
            $originBranchId,
            $receiverArea?->delivery_zone_id,
            $zoneType,
            $bookingType,
            $parcelCategory,
            $weight,
        );

        $merchantPricing = $this->resolveMerchantPricing($merchant, $zoneType, $bookingType, $parcelCategory);

        // Precedence for delivery & extra KG charges:
        // MerchantPricing override > Merchant.default_inside_city_charge > PricingRule > DeliveryZone > Hardcoded fallback
        if ($pricingRule) {
            $baseRate = Money::normalize($pricingRule->base_charge);
            $extraKgRate = Money::normalize($pricingRule->extra_kg_charge);
        }

        if ($zoneType === 'inside_city' && $merchant && $merchant->default_inside_city_charge !== null) {
            $baseRate = Money::normalize($merchant->default_inside_city_charge);
        }

        if ($merchantPricing) {
            if ($merchantPricing->base_charge !== null) {
                $baseRate = Money::normalize($merchantPricing->base_charge);
            }
            if ($merchantPricing->extra_kg_charge !== null) {
                $extraKgRate = Money::normalize($merchantPricing->extra_kg_charge);
            }
        }

        $baseWeightKg = $pricingRule ? max(1.0, (float) $pricingRule->base_weight_kg) : 1.0;
        $baseWeight = number_format($baseWeightKg, 3, '.', '');
        $extraWeight = max(0, $ceilWeight - (int) ceil($baseWeightKg));
        $extraWeightCharge = Money::mul((string) $extraWeight, $extraKgRate);

        // COD percentage: MerchantPricing > PricingRule (explicit) > Merchant profile > 1.00%
        $codPercent = $merchant ? (float) $merchant->cod_charge_percent : 1.0;
        if ($pricingRule && $pricingRule->cod_charge_percent !== null) {
            $codPercent = (float) $pricingRule->cod_charge_percent;
        }
        if ($merchantPricing && $merchantPricing->cod_charge_percent !== null) {
            $codPercent = (float) $merchantPricing->cod_charge_percent;
        }

        $codCharge = '0.00';
        if ($paymentType === 'cod' && Money::compare($codAmount, '0.00') > 0 && $codPercent > 0) {
            $codCharge = Money::div(Money::mul($codAmount, number_format($codPercent, 2, '.', '')), '100.00');
        }

        $fragileCharge = '0.00';
        if ($isFragile) {
            $fragileCharge = $merchantPricing && $merchantPricing->fragile_charge !== null
                ? Money::normalize($merchantPricing->fragile_charge)
                : ($pricingRule && Money::compare($pricingRule->fragile_charge, '0.00') > 0
                    ? Money::normalize($pricingRule->fragile_charge)
                    : '20.00');
        }

        $expressCharge = match ($bookingType) {
            'same_day' => '50.00',
            'express' => '30.00',
            'next_day' => '20.00',
            default => '0.00',
        };
        if (in_array($bookingType, ['same_day', 'express', 'next_day'], true)) {
            if ($pricingRule && $pricingRule->booking_type === $bookingType && Money::compare($pricingRule->express_charge, '0.00') > 0) {
                $expressCharge = Money::normalize($pricingRule->express_charge);
            }
            if ($merchantPricing && $merchantPricing->express_charge !== null) {
                $expressCharge = Money::normalize($merchantPricing->express_charge);
            }
        }

        $packagingCharge = '0.00';
        if ($packagingRequired) {
            $packagingCharge = $pricingRule && Money::compare($pricingRule->packaging_charge, '0.00') > 0
                ? Money::normalize($pricingRule->packaging_charge)
                : '15.00';
        }

        $insuranceCharge = '0.00';
        if ($insuranceRequired && Money::compare($productValue, '0.00') > 0) {
            $insPct = $pricingRule && (float) $pricingRule->insurance_percent > 0
                ? number_format((float) $pricingRule->insurance_percent, 2, '.', '')
                : '1.00';
            $insuranceCharge = Money::div(Money::mul($productValue, $insPct), '100.00');
        }

        $remoteCharge = '0.00';
        if ($zoneType === 'remote') {
            $remoteCharge = $merchantPricing && $merchantPricing->remote_charge !== null
                ? Money::normalize($merchantPricing->remote_charge)
                : ($pricingRule && Money::compare($pricingRule->remote_charge, '0.00') > 0
                    ? Money::normalize($pricingRule->remote_charge)
                    : '30.00');
        }

        $gross = Money::add(
            Money::add(Money::add($baseRate, $extraWeightCharge), Money::add($codCharge, $fragileCharge)),
            Money::add(Money::add($expressCharge, $packagingCharge), Money::add($insuranceCharge, $remoteCharge)),
        );

        $manualDiscount = Money::normalize($input['discount_amount'] ?? 0);
        if (Money::compare($manualDiscount, '0.00') < 0) {
            $manualDiscount = '0.00';
        }

        $contractDiscount = '0.00';
        if ($merchantPricing && (float) $merchantPricing->discount_percent > 0) {
            $deliverySubtotal = Money::add(Money::add($baseRate, $extraWeightCharge), $expressCharge);
            $contractDiscount = Money::div(
                Money::mul($deliverySubtotal, number_format((float) $merchantPricing->discount_percent, 2, '.', '')),
                '100.00',
            );
        }

        $promoCodeInput = strtoupper(trim((string) ($input['promo_code'] ?? '')));
        $promoResult = $promoCodeInput !== ''
            ? $this->evaluatePromo($companyId ? (int) $companyId : null, $promoCodeInput, $bookingType, $gross)
            : ['valid' => true, 'promo' => null, 'discount' => '0.00', 'message' => null];

        $discountAmount = Money::add($manualDiscount, Money::add($contractDiscount, $promoResult['discount']));
        if (Money::compare($discountAmount, $gross) > 0) {
            $discountAmount = $gross;
        }

        $totalCharge = Money::sub($gross, $discountAmount);
        if (Money::compare($totalCharge, '0.00') < 0) {
            $totalCharge = '0.00';
        }

        $merchantNetPayable = $paymentType === 'cod'
            ? Money::sub($codAmount, $totalCharge)
            : '0.00';

        /** @var PromoCode|null $promo */
        $promo = $promoResult['promo'];

        return [
            'pricing_rule_id' => $pricingRule?->id,
            'merchant_pricing_id' => $merchantPricing?->id,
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
            'promo_code' => $promo?->code,
            'total_charge' => $totalCharge,
            'merchant_net_payable' => $merchantNetPayable,
            'applied_promo_id' => $promo?->id,
            'applied_rule_name' => $pricingRule?->name,
            'promo_valid' => $promoResult['valid'],
            'promo_message' => $promoResult['message'],
            'pricing_snapshot_json' => [
                'captured_at' => now()->toIso8601String(),
                'pricing_rule_id' => $pricingRule?->id,
                'pricing_rule_name' => $pricingRule?->name,
                'merchant_pricing_id' => $merchantPricing?->id,
                'merchant_discount_percent' => $merchantPricing ? (string) $merchantPricing->discount_percent : '0.00',
                'promo_code' => $promo?->code,
                'promo_discount' => $promoResult['discount'],
                'zone_type' => $zoneType,
                'base_rate_1kg' => $baseRate,
                'extra_kg_rate' => $extraKgRate,
                'billed_weight_kg' => $ceilWeight,
                'cod_percent' => number_format($codPercent, 2, '.', ''),
                'booking_type' => $bookingType,
                'parcel_category' => $parcelCategory,
                'packaging_required' => $packagingRequired,
                'insurance_required' => $insuranceRequired,
                'payment_type' => $paymentType,
                'merchant_id' => $merchant?->id,
            ],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function defaultRatesForZone(string $zoneType): array
    {
        return match ($zoneType) {
            'outside_city' => ['120.00', '25.00'],
            'remote' => ['150.00', '35.00'],
            'sub_city', 'sub_urban' => ['85.00', '20.00'],
            default => ['60.00', '15.00'],
        };
    }

    private function resolvePricingRule(
        ?int $companyId,
        ?int $branchId,
        ?int $deliveryZoneId,
        string $zoneType,
        string $bookingType,
        string $parcelCategory,
        float $weightKg,
    ): ?PricingRule {
        if (! Schema::hasTable('pricing_rules')) {
            return null;
        }

        $today = now()->toDateString();

        $candidates = PricingRule::query()
            ->where('is_active', true)
            ->where(function ($q) use ($companyId): void {
                $q->whereNull('company_id');
                if ($companyId) {
                    $q->orWhere('company_id', $companyId);
                }
            })
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
            ->where('min_weight_kg', '<=', $weightKg)
            ->where(fn ($q) => $q->whereNull('max_weight_kg')->orWhere('max_weight_kg', '>=', $weightKg))
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($sub) => $sub->orWhere('branch_id', $branchId)))
            ->where(fn ($q) => $q->whereNull('delivery_zone_id')->when($deliveryZoneId, fn ($sub) => $sub->orWhere('delivery_zone_id', $deliveryZoneId)))
            ->where(fn ($q) => $q->whereNull('zone_type')->orWhere('zone_type', $zoneType))
            ->where(fn ($q) => $q->whereNull('booking_type')->orWhere('booking_type', $bookingType))
            ->where(fn ($q) => $q->whereNull('parcel_category')->orWhere('parcel_category', $parcelCategory))
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        return $candidates->sort(function (PricingRule $a, PricingRule $b): int {
            if ($a->priority !== $b->priority) {
                return $b->priority <=> $a->priority;
            }

            $specA = $this->ruleSpecificity($a);
            $specB = $this->ruleSpecificity($b);
            if ($specA !== $specB) {
                return $specB <=> $specA;
            }

            return $b->id <=> $a->id;
        })->first();
    }

    private function ruleSpecificity(PricingRule $rule): int
    {
        return ($rule->company_id ? 16 : 0)
            + ($rule->branch_id ? 8 : 0)
            + ($rule->delivery_zone_id ? 8 : 0)
            + ($rule->zone_type ? 4 : 0)
            + ($rule->booking_type ? 2 : 0)
            + ($rule->parcel_category ? 2 : 0)
            + ($rule->max_weight_kg !== null ? 1 : 0);
    }

    private function resolveMerchantPricing(
        ?Merchant $merchant,
        string $zoneType,
        string $bookingType,
        string $parcelCategory,
    ): ?MerchantPricing {
        if (! $merchant || ! Schema::hasTable('merchant_pricings')) {
            return null;
        }

        $today = now()->toDateString();

        $candidates = MerchantPricing::query()
            ->where('merchant_id', $merchant->id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
            ->where(fn ($q) => $q->whereNull('zone_type')->orWhere('zone_type', $zoneType))
            ->where(fn ($q) => $q->whereNull('booking_type')->orWhere('booking_type', $bookingType))
            ->where(fn ($q) => $q->whereNull('parcel_category')->orWhere('parcel_category', $parcelCategory))
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        return $candidates->sort(function (MerchantPricing $a, MerchantPricing $b): int {
            $specA = ($a->zone_type ? 4 : 0) + ($a->booking_type ? 2 : 0) + ($a->parcel_category ? 1 : 0);
            $specB = ($b->zone_type ? 4 : 0) + ($b->booking_type ? 2 : 0) + ($b->parcel_category ? 1 : 0);
            if ($specA !== $specB) {
                return $specB <=> $specA;
            }

            return $b->id <=> $a->id;
        })->first();
    }

    /**
     * @return array{valid: bool, promo: ?PromoCode, discount: string, message: ?string}
     */
    private function evaluatePromo(?int $companyId, string $code, string $bookingType, string $gross): array
    {
        if (! $companyId || ! Schema::hasTable('promo_codes')) {
            return ['valid' => false, 'promo' => null, 'discount' => '0.00', 'message' => 'Promo code unavailable for this booking context.'];
        }

        $promo = PromoCode::query()
            ->where('company_id', $companyId)
            ->where('code', $code)
            ->first();

        if (! $promo || ! $promo->is_active) {
            return ['valid' => false, 'promo' => null, 'discount' => '0.00', 'message' => "Promo code {$code} is invalid or inactive."];
        }

        $today = now()->toDateString();
        if (($promo->valid_from && $promo->valid_from->toDateString() > $today) || ($promo->valid_to && $promo->valid_to->toDateString() < $today)) {
            return ['valid' => false, 'promo' => null, 'discount' => '0.00', 'message' => "Promo code {$code} is outside its valid dates."];
        }

        if ($promo->usage_limit !== null && $promo->used_count >= $promo->usage_limit) {
            return ['valid' => false, 'promo' => null, 'discount' => '0.00', 'message' => "Promo code {$code} usage limit has been reached."];
        }

        if ($promo->applicable_booking_type && $promo->applicable_booking_type !== $bookingType) {
            return ['valid' => false, 'promo' => null, 'discount' => '0.00', 'message' => "Promo code {$code} only applies to {$promo->applicable_booking_type} bookings."];
        }

        if (Money::compare($gross, (string) $promo->min_order_charge) < 0) {
            return ['valid' => false, 'promo' => null, 'discount' => '0.00', 'message' => "Minimum charge of {$promo->min_order_charge} is required for promo {$code}."];
        }

        $discount = $promo->discount_type === 'percentage'
            ? Money::div(Money::mul($gross, (string) $promo->discount_value), '100.00')
            : Money::normalize($promo->discount_value);

        if ($promo->max_discount_amount !== null && Money::compare($discount, (string) $promo->max_discount_amount) > 0) {
            $discount = Money::normalize($promo->max_discount_amount);
        }

        return [
            'valid' => true,
            'promo' => $promo,
            'discount' => $discount,
            'message' => "Promo {$promo->code} applied (-{$discount})",
        ];
    }
}
