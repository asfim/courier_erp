<?php

namespace App\Modules\Parcel\Services;

use App\Modules\Merchant\Models\Merchant;
use App\Modules\Pricing\Services\DynamicPricingService;

class ChargeEstimatorService
{
    public function __construct(
        private readonly ?DynamicPricingService $dynamicPricing = null,
    ) {}

    /**
     * Compute a deterministic booking-time pricing snapshot using exact decimal arithmetic.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function calculate(array $input, ?Merchant $merchant = null): array
    {
        $engine = $this->dynamicPricing ?? app(DynamicPricingService::class);

        return $engine->calculate($input, $merchant);
    }
}
