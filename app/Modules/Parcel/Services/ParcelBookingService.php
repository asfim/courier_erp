<?php

namespace App\Modules\Parcel\Services;

use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Integration\Services\NotificationDispatcher;
use App\Modules\Integration\Services\WebhookService;
use App\Modules\Location\Models\Area;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Models\ParcelCharge;
use App\Modules\Parcel\Models\ParcelItem;
use App\Modules\Parcel\Models\ParcelStatusHistory;
use App\Modules\Pricing\Models\PromoCode;
use App\Support\Money\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ParcelBookingService
{
    public function __construct(
        private readonly TrackingNumberService $trackingNumbers,
        private readonly ChargeEstimatorService $estimator,
        private readonly ParcelStateMachine $stateMachine,
    ) {}

    /**
     * Create a single parcel booking with atomic tracking number, customer sync, and pricing snapshot.
     *
     * @param  array<string, mixed>  $payload
     */
    public function book(array $payload, User $actor, string $source = 'web'): Parcel
    {
        if (! empty($payload['idempotency_key'])) {
            $existing = Parcel::query()->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing) {
                return $existing->load(['charge', 'statusHistories', 'items']);
            }
        }

        $parcel = DB::transaction(function () use ($payload, $actor, $source): Parcel {
            $companyId = (int) $payload['company_id'];
            $originBranchId = (int) $payload['origin_branch_id'];

            $merchant = ! empty($payload['merchant_id'])
                ? Merchant::query()->where('company_id', $companyId)->find((int) $payload['merchant_id'])
                : null;

            $customer = $this->resolveOrCreateCustomer($companyId, $originBranchId, $payload);

            $destinationBranchId = $payload['destination_branch_id'] ?? null;
            if (! $destinationBranchId && ! empty($payload['receiver_area_id'])) {
                $area = Area::query()->with('deliveryZone')->find((int) $payload['receiver_area_id']);
                $destinationBranchId = $area?->branch_id ?? $area?->deliveryZone?->default_branch_id;
            }
            if (! $destinationBranchId) {
                $destinationBranchId = $originBranchId;
            }

            $trackingNumber = $this->trackingNumbers->generate($companyId);
            $charges = $this->resolveBookingCharges($payload, $companyId, $merchant);

            if (! empty($charges['applied_promo_id'])) {
                /** @var PromoCode $promoLocked */
                $promoLocked = PromoCode::query()->lockForUpdate()->findOrFail((int) $charges['applied_promo_id']);
                if ($promoLocked->usage_limit !== null && $promoLocked->used_count >= $promoLocked->usage_limit) {
                    throw new \DomainException("Promo code {$promoLocked->code} has reached its usage limit.");
                }
                $promoLocked->increment('used_count');
            }

            $initialStatus = $source === 'merchant_portal' ? 'Pickup Requested' : 'Booking Created';
            $approvalStatus = ($merchant && $merchant->status !== 'active') ? 'pending' : 'approved';

            $parcel = Parcel::create([
                'company_id' => $companyId,
                'origin_branch_id' => $originBranchId,
                'destination_branch_id' => $destinationBranchId,
                'current_branch_id' => $originBranchId,
                'merchant_id' => $merchant?->id,
                'customer_id' => $customer->id,
                'booked_by' => $actor->id,
                'tracking_number' => $trackingNumber,
                'invoice_number' => $payload['invoice_number'] ?? null,
                'booking_source' => $source,
                'parcel_category' => $payload['parcel_category'] ?? 'regular',
                'booking_type' => $payload['booking_type'] ?? 'regular',
                'payment_type' => $payload['payment_type'] ?? 'cod',
                'sender_name' => $payload['sender_name'],
                'sender_phone' => $payload['sender_phone'],
                'sender_alt_phone' => $payload['sender_alt_phone'] ?? null,
                'sender_address' => $payload['sender_address'],
                'sender_division_id' => $payload['sender_division_id'] ?? null,
                'sender_district_id' => $payload['sender_district_id'] ?? null,
                'sender_upazila_id' => $payload['sender_upazila_id'] ?? null,
                'sender_area_id' => $payload['sender_area_id'] ?? null,
                'receiver_name' => $payload['receiver_name'],
                'receiver_phone' => $payload['receiver_phone'],
                'receiver_alt_phone' => $payload['receiver_alt_phone'] ?? null,
                'receiver_address' => $payload['receiver_address'],
                'receiver_division_id' => $payload['receiver_division_id'] ?? null,
                'receiver_district_id' => $payload['receiver_district_id'] ?? null,
                'receiver_upazila_id' => $payload['receiver_upazila_id'] ?? null,
                'receiver_area_id' => $payload['receiver_area_id'] ?? null,
                'receiver_landmark' => $payload['receiver_landmark'] ?? null,
                'product_description' => $payload['product_description'],
                'quantity' => (int) ($payload['quantity'] ?? 1),
                'weight_kg' => $payload['weight_kg'] ?? '1.000',
                'product_value' => $payload['product_value'] ?? '0.00',
                'cod_amount' => ($payload['payment_type'] ?? 'cod') === 'cod' ? ($payload['cod_amount'] ?? '0.00') : '0.00',
                'prepaid_amount' => $payload['prepaid_amount'] ?? '0.00',
                'is_fragile' => ! empty($payload['is_fragile']),
                'special_instructions' => $payload['special_instructions'] ?? null,
                'image_path' => $payload['image_path'] ?? null,
                'current_status' => $initialStatus,
                'approval_status' => $approvalStatus,
                'approved_by' => $approvalStatus === 'approved' ? $actor->id : null,
                'approved_at' => $approvalStatus === 'approved' ? now() : null,
                'scheduled_delivery_date' => $payload['scheduled_delivery_date'] ?? null,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
                'original_parcel_id' => $payload['original_parcel_id'] ?? null,
            ]);

            ParcelCharge::create(array_merge(
                Arr::only($charges, (new ParcelCharge())->getFillable()),
                [
                    'parcel_id' => $parcel->id,
                    'created_at' => now(),
                ],
            ));

            if (! empty($payload['items']) && is_array($payload['items'])) {
                foreach ($payload['items'] as $item) {
                    if (empty($item['item_name'])) {
                        continue;
                    }
                    ParcelItem::create([
                        'parcel_id' => $parcel->id,
                        'item_name' => $item['item_name'],
                        'sku' => $item['sku'] ?? null,
                        'quantity' => (int) ($item['quantity'] ?? 1),
                        'unit_weight_kg' => $item['unit_weight_kg'] ?? '0.500',
                        'unit_value' => $item['unit_value'] ?? '0.00',
                        'notes' => $item['notes'] ?? null,
                    ]);
                }
            }

            ParcelStatusHistory::create([
                'parcel_id' => $parcel->id,
                'previous_status' => null,
                'new_status' => $initialStatus,
                'updated_by' => $actor->id,
                'branch_id' => $originBranchId,
                'remarks' => "Booked via {$source}",
                'is_public_visible' => true,
                'created_at' => now(),
            ]);

            return $parcel->load(['charge', 'statusHistories', 'items']);
        });

        app(NotificationDispatcher::class)->dispatchParcelNotification($parcel->load(['merchant.user', 'customer.user']), 'parcel.booked');

        if ($parcel->merchant_id) {
            app(WebhookService::class)->dispatchMerchantEvent(
                $parcel->company_id,
                (int) $parcel->merchant_id,
                'parcel.booked',
                [
                    'tracking_number' => $parcel->tracking_number,
                    'status' => $parcel->current_status,
                    'cod_amount' => $parcel->cod_amount,
                    'total_charge' => $parcel->charge?->total_charge,
                ],
                $parcel->id,
            );
        }

        return $parcel;
    }

    /**
     * Update an editable parcel before dispatch/pickup and refresh its pricing snapshot.
     *
     * @param  array<string, mixed>  $payload
     */
    public function updateBooking(Parcel $parcel, array $payload, User $actor): Parcel
    {
        if (! $parcel->isEditable()) {
            throw new \DomainException("Parcel {$parcel->tracking_number} cannot be edited in status [{$parcel->current_status}].");
        }

        return DB::transaction(function () use ($parcel, $payload, $actor): Parcel {
            /** @var Parcel $locked */
            $locked = Parcel::query()->with('charge')->lockForUpdate()->findOrFail($parcel->id);

            $companyId = ! empty($payload['company_id']) ? (int) $payload['company_id'] : (int) $locked->company_id;
            $originBranchId = ! empty($payload['origin_branch_id']) ? (int) $payload['origin_branch_id'] : (int) $locked->origin_branch_id;

            if (array_key_exists('merchant_id', $payload)) {
                $merchant = ! empty($payload['merchant_id'])
                    ? Merchant::query()->where('company_id', $companyId)->find((int) $payload['merchant_id'])
                    : null;
            } else {
                $merchant = $locked->merchant;
            }

            if (array_key_exists('destination_branch_id', $payload)) {
                $destinationBranchId = ! empty($payload['destination_branch_id']) ? (int) $payload['destination_branch_id'] : null;
                $receiverAreaId = $payload['receiver_area_id'] ?? $locked->receiver_area_id;
                if (! $destinationBranchId && ! empty($receiverAreaId)) {
                    $area = Area::query()->with('deliveryZone')->find((int) $receiverAreaId);
                    $destinationBranchId = $area?->branch_id ?? $area?->deliveryZone?->default_branch_id;
                }
                if (! $destinationBranchId) {
                    $destinationBranchId = $originBranchId;
                }
            } else {
                $destinationBranchId = $locked->destination_branch_id;
            }

            $currentBranchId = $locked->current_branch_id;
            if ($locked->current_status === 'Booking Created' || (int) $locked->current_branch_id === (int) $parcel->origin_branch_id) {
                $currentBranchId = $originBranchId;
            }

            $locked->update([
                'company_id' => $companyId,
                'origin_branch_id' => $originBranchId,
                'current_branch_id' => $currentBranchId,
                'destination_branch_id' => $destinationBranchId,
                'merchant_id' => $merchant?->id,
                'invoice_number' => array_key_exists('invoice_number', $payload) ? $payload['invoice_number'] : $locked->invoice_number,
                'parcel_category' => $payload['parcel_category'] ?? $locked->parcel_category,
                'booking_type' => $payload['booking_type'] ?? $locked->booking_type,
                'payment_type' => $payload['payment_type'] ?? $locked->payment_type,
                'sender_name' => $payload['sender_name'],
                'sender_phone' => $payload['sender_phone'],
                'sender_alt_phone' => $payload['sender_alt_phone'] ?? null,
                'sender_address' => $payload['sender_address'],
                'sender_division_id' => array_key_exists('sender_division_id', $payload) ? $payload['sender_division_id'] : $locked->sender_division_id,
                'sender_district_id' => array_key_exists('sender_district_id', $payload) ? $payload['sender_district_id'] : $locked->sender_district_id,
                'sender_upazila_id' => array_key_exists('sender_upazila_id', $payload) ? $payload['sender_upazila_id'] : $locked->sender_upazila_id,
                'sender_area_id' => array_key_exists('sender_area_id', $payload) ? $payload['sender_area_id'] : $locked->sender_area_id,
                'receiver_name' => $payload['receiver_name'],
                'receiver_phone' => $payload['receiver_phone'],
                'receiver_alt_phone' => $payload['receiver_alt_phone'] ?? null,
                'receiver_address' => $payload['receiver_address'],
                'receiver_division_id' => array_key_exists('receiver_division_id', $payload) ? $payload['receiver_division_id'] : $locked->receiver_division_id,
                'receiver_district_id' => array_key_exists('receiver_district_id', $payload) ? $payload['receiver_district_id'] : $locked->receiver_district_id,
                'receiver_upazila_id' => array_key_exists('receiver_upazila_id', $payload) ? $payload['receiver_upazila_id'] : $locked->receiver_upazila_id,
                'receiver_area_id' => array_key_exists('receiver_area_id', $payload) ? $payload['receiver_area_id'] : $locked->receiver_area_id,
                'receiver_landmark' => $payload['receiver_landmark'] ?? null,
                'product_description' => $payload['product_description'],
                'quantity' => (int) ($payload['quantity'] ?? $locked->quantity),
                'weight_kg' => $payload['weight_kg'] ?? $locked->weight_kg,
                'product_value' => $payload['product_value'] ?? $locked->product_value,
                'cod_amount' => ($payload['payment_type'] ?? $locked->payment_type) === 'cod' ? ($payload['cod_amount'] ?? '0.00') : '0.00',
                'prepaid_amount' => $payload['prepaid_amount'] ?? $locked->prepaid_amount,
                'is_fragile' => ! empty($payload['is_fragile']),
                'special_instructions' => $payload['special_instructions'] ?? null,
                'scheduled_delivery_date' => array_key_exists('scheduled_delivery_date', $payload) ? $payload['scheduled_delivery_date'] : $locked->scheduled_delivery_date,
                'image_path' => $payload['image_path'] ?? $locked->image_path,
            ]);

            $chargeKeys = [
                'promo_code',
                'packaging_required',
                'insurance_required',
                'pricing_zone',
                'delivery_charge',
                'extra_weight_charge',
                'cod_charge',
                'fragile_charge',
                'express_charge',
                'packaging_charge',
                'insurance_charge',
                'remote_charge',
                'surcharges_total',
                'discount_amount',
                'total_charge',
                'merchant_net_payable',
                'charge_form_mode',
                'manual_charge_fields',
            ];
            $pricingInput = array_merge(
                $locked->toArray(),
                Arr::only($payload, $chargeKeys),
            );
            $charges = $this->resolveBookingCharges($pricingInput, $companyId, $merchant, $locked->charge);

            if (! empty($charges['applied_promo_id'])) {
                $newPromoCode = strtoupper(trim((string) ($charges['promo_code'] ?? '')));
                $prevPromoCode = strtoupper(trim((string) ($locked->charge?->promo_code ?? '')));
                if ($newPromoCode !== '' && $newPromoCode !== $prevPromoCode) {
                    /** @var PromoCode $promoLocked */
                    $promoLocked = PromoCode::query()->lockForUpdate()->findOrFail((int) $charges['applied_promo_id']);
                    if ($promoLocked->usage_limit !== null && $promoLocked->used_count >= $promoLocked->usage_limit) {
                        throw new \DomainException("Promo code {$promoLocked->code} has reached its usage limit.");
                    }
                    $promoLocked->increment('used_count');
                }
            }

            $locked->charge()->updateOrCreate(
                ['parcel_id' => $locked->id],
                Arr::only($charges, (new ParcelCharge())->getFillable()),
            );

            AuditLogger::log('parcel_booking_edited', 'parcels', $locked, null, ['total_charge' => $charges['total_charge']], "Booking edited for {$locked->tracking_number}", $actor->id);

            return $locked->fresh(['charge', 'statusHistories']);
        });
    }

    public function cancel(Parcel $parcel, User $actor, string $reason): Parcel
    {
        $this->stateMachine->transition($parcel, 'Cancelled', $actor, [
            'remarks' => $reason,
            'branch_id' => $parcel->current_branch_id,
        ]);

        return $parcel->fresh();
    }

    public function setApproval(Parcel $parcel, User $actor, string $decision): Parcel
    {
        $parcel->update([
            'approval_status' => $decision,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);

        if ($decision === 'rejected' && $parcel->isCancellable()) {
            $this->stateMachine->transition($parcel, 'Cancelled', $actor, ['remarks' => 'Booking rejected during approval']);
        }

        return $parcel->fresh();
    }

    /**
     * Import parcel bookings from a CSV file (compatible with Excel CSV export).
     *
     * @return array{created: int, failed: int, errors: list<string>}
     */
    public function importFromCsv(
        UploadedFile $file,
        User $actor,
        int $companyId,
        int $originBranchId,
        ?int $merchantId = null,
    ): array {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw new \RuntimeException('Unable to read uploaded CSV file.');
        }

        $header = fgetcsv($handle);
        if (! $header) {
            fclose($handle);

            return ['created' => 0, 'failed' => 0, 'errors' => ['Uploaded file is empty.']];
        }

        $normalizedHeader = array_map(fn ($col) => strtolower(trim((string) $col)), $header);
        $created = 0;
        $failed = 0;
        $errors = [];
        $rowIndex = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $rowIndex++;
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($normalizedHeader as $i => $colName) {
                $assoc[$colName] = trim((string) ($row[$i] ?? ''));
            }

            if (empty($assoc['receiver_name']) || empty($assoc['receiver_phone']) || empty($assoc['receiver_address'])) {
                $failed++;
                $errors[] = "Row {$rowIndex}: receiver_name, receiver_phone, and receiver_address are required.";

                continue;
            }

            try {
                $merchant = $merchantId ? Merchant::query()->find($merchantId) : null;
                $this->book([
                    'company_id' => $companyId,
                    'origin_branch_id' => $originBranchId,
                    'merchant_id' => $merchantId,
                    'invoice_number' => ($assoc['invoice_number'] ?? '') !== '' ? $assoc['invoice_number'] : null,
                    'parcel_category' => ($assoc['parcel_category'] ?? '') !== '' ? $assoc['parcel_category'] : 'regular',
                    'booking_type' => ($assoc['booking_type'] ?? '') !== '' ? $assoc['booking_type'] : 'regular',
                    'payment_type' => ($assoc['payment_type'] ?? '') !== '' ? $assoc['payment_type'] : 'cod',
                    'sender_name' => ($assoc['sender_name'] ?? '') !== '' ? $assoc['sender_name'] : ($merchant?->business_name ?? $actor->name),
                    'sender_phone' => ($assoc['sender_phone'] ?? '') !== '' ? $assoc['sender_phone'] : ($merchant?->phone ?? ($actor->phone ?? '01700000000')),
                    'sender_address' => ($assoc['sender_address'] ?? '') !== '' ? $assoc['sender_address'] : ($merchant?->address ?? 'Origin Branch Counter'),
                    'receiver_name' => $assoc['receiver_name'],
                    'receiver_phone' => $assoc['receiver_phone'],
                    'receiver_address' => $assoc['receiver_address'],
                    'product_description' => ($assoc['product_description'] ?? '') !== '' ? $assoc['product_description'] : 'Merchant Parcel',
                    'quantity' => max(1, (int) (($assoc['quantity'] ?? '') !== '' ? $assoc['quantity'] : 1)),
                    'weight_kg' => max(0.1, (float) (($assoc['weight_kg'] ?? '') !== '' ? $assoc['weight_kg'] : 1.0)),
                    'cod_amount' => (float) (($assoc['cod_amount'] ?? '') !== '' ? $assoc['cod_amount'] : 0),
                    'product_value' => (float) (($assoc['product_value'] ?? '') !== '' ? $assoc['product_value'] : 0),
                    'is_fragile' => in_array(strtolower((string) ($assoc['is_fragile'] ?? '')), ['1', 'true', 'yes'], true),
                    'special_instructions' => ($assoc['special_instructions'] ?? '') !== '' ? $assoc['special_instructions'] : null,
                ], $actor, 'csv_import');
                $created++;
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = "Row {$rowIndex}: {$e->getMessage()}";
            }
        }

        fclose($handle);

        return ['created' => $created, 'failed' => $failed, 'errors' => $errors];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveOrCreateCustomer(int $companyId, int $branchId, array $payload): Customer
    {
        if (! empty($payload['customer_id'])) {
            $found = Customer::query()->where('company_id', $companyId)->find((int) $payload['customer_id']);
            if ($found) {
                return $found;
            }
        }

        $phone = trim((string) $payload['receiver_phone']);
        $customer = Customer::query()
            ->where('company_id', $companyId)
            ->where('phone', $phone)
            ->first();

        if (! $customer) {
            $nextNum = (int) Customer::withTrashed()->where('company_id', $companyId)->count() + 1;
            $customer = Customer::create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'customer_code' => sprintf('CUS-%05d', $nextNum),
                'name' => $payload['receiver_name'],
                'phone' => $phone,
                'alternative_phone' => $payload['receiver_alt_phone'] ?? null,
                'status' => 'active',
            ]);
        }

        return $customer;
    }

    /**
     * Resolve booking charges from the dynamic pricing engine and apply any authorized manual overrides.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function resolveBookingCharges(array $payload, int $companyId, ?Merchant $merchant, ?ParcelCharge $existingCharge = null): array
    {
        $isFormMode = ! empty($payload['charge_form_mode']);
        $manualFields = $this->parseManualChargeFields($payload['manual_charge_fields'] ?? null);

        $isOverridden = static function (string $field) use ($isFormMode, $manualFields, $payload): bool {
            if (! array_key_exists($field, $payload) || $payload[$field] === null || $payload[$field] === '') {
                return false;
            }

            return $isFormMode ? in_array($field, $manualFields, true) : true;
        };

        $calcInput = array_merge($payload, ['company_id' => $companyId]);
        if ($isFormMode) {
            // Avoid double-counting promo/contract discounts displayed in the UI discount input.
            unset($calcInput['discount_amount']);
        }
        if ($isOverridden('pricing_zone')) {
            $calcInput['zone_type'] = (string) $payload['pricing_zone'];
            $calcInput['force_zone'] = true;
        }

        $charges = $this->estimator->calculate($calcInput, $merchant);

        $enteredPromo = strtoupper(trim((string) ($payload['promo_code'] ?? '')));
        $existingPromo = strtoupper(trim((string) ($existingCharge?->promo_code ?? '')));
        if ($enteredPromo !== '' && ! ($charges['promo_valid'] ?? false)) {
            if ($existingPromo !== '' && $enteredPromo === $existingPromo) {
                // Re-saving an existing parcel that already claimed this promo code on initial booking.
                $charges['promo_code'] = $existingCharge->promo_code;
                $charges['promo_valid'] = true;
                $charges['promo_message'] = "Promo {$existingCharge->promo_code} retained";
            } else {
                throw new \DomainException((string) ($charges['promo_message'] ?? 'Promo code is invalid or expired.'));
            }
        }

        $appliedOverrides = [];

        if ($isOverridden('pricing_zone')) {
            $charges['pricing_zone'] = (string) $payload['pricing_zone'];
            $appliedOverrides[] = 'pricing_zone';
        }

        $componentFields = [
            'delivery_charge',
            'extra_weight_charge',
            'cod_charge',
            'fragile_charge',
            'express_charge',
            'packaging_charge',
            'insurance_charge',
            'remote_charge',
        ];
        foreach ($componentFields as $field) {
            if ($isOverridden($field)) {
                $val = Money::normalize($payload[$field]);
                $charges[$field] = Money::compare($val, '0.00') < 0 ? '0.00' : $val;
                $appliedOverrides[] = $field;
            }
        }

        if ($isOverridden('surcharges_total')) {
            $targetSurcharges = Money::normalize($payload['surcharges_total']);
            $targetSurcharges = Money::compare($targetSurcharges, '0.00') < 0 ? '0.00' : $targetSurcharges;
            $this->reconcileSurchargesTotal($charges, $targetSurcharges);
            $appliedOverrides[] = 'surcharges_total';
        }

        $gross = $this->sumGrossCharges($charges);

        if ($isFormMode && $isOverridden('discount_amount')) {
            $discount = Money::normalize($payload['discount_amount']);
            if (Money::compare($discount, '0.00') < 0) {
                $discount = '0.00';
            }
            if (Money::compare($discount, $gross) > 0) {
                $discount = $gross;
            }
            $charges['discount_amount'] = $discount;
            $appliedOverrides[] = 'discount_amount';
        }

        $computedTotal = Money::sub($gross, $charges['discount_amount']);
        if (Money::compare($computedTotal, '0.00') < 0) {
            $computedTotal = '0.00';
        }

        if ($isOverridden('total_charge')) {
            $targetTotal = Money::normalize($payload['total_charge']);
            $targetTotal = Money::compare($targetTotal, '0.00') < 0 ? '0.00' : $targetTotal;

            if (Money::compare($targetTotal, $computedTotal) < 0) {
                $diff = Money::sub($computedTotal, $targetTotal);
                if (! $isOverridden('discount_amount')) {
                    $charges['discount_amount'] = Money::add($charges['discount_amount'], $diff);
                } else {
                    $this->reduceChargeComponents($charges, $diff);
                }
            } elseif (Money::compare($targetTotal, $computedTotal) > 0) {
                $diff = Money::sub($targetTotal, $computedTotal);
                $charges['delivery_charge'] = Money::add($charges['delivery_charge'], $diff);
            }

            $charges['total_charge'] = $targetTotal;
            $appliedOverrides[] = 'total_charge';
        } else {
            $charges['total_charge'] = $computedTotal;
        }

        if ($isOverridden('merchant_net_payable')) {
            $charges['merchant_net_payable'] = Money::normalize($payload['merchant_net_payable']);
            $appliedOverrides[] = 'merchant_net_payable';
        } else {
            $paymentType = (string) ($payload['payment_type'] ?? 'cod');
            $codAmount = $paymentType === 'cod' ? Money::normalize($payload['cod_amount'] ?? 0) : '0.00';
            $charges['merchant_net_payable'] = $paymentType === 'cod'
                ? Money::sub($codAmount, $charges['total_charge'])
                : '0.00';
        }

        if ($appliedOverrides !== []) {
            $snapshot = is_array($charges['pricing_snapshot_json'] ?? null) ? $charges['pricing_snapshot_json'] : [];
            $snapshot['zone_type'] = $charges['pricing_zone'];
            $snapshot['total_charge'] = $charges['total_charge'];
            $snapshot['merchant_net_payable'] = $charges['merchant_net_payable'];
            $snapshot['manual_overrides'] = array_values(array_unique($appliedOverrides));
            $charges['pricing_snapshot_json'] = $snapshot;
        }

        return $charges;
    }

    /**
     * @return list<string>
     */
    private function parseManualChargeFields(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map('strval', $raw)));
        }

        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('strval', $decoded)));
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /**
     * @param  array<string, mixed>  $charges
     */
    private function sumGrossCharges(array $charges): string
    {
        return Money::add(
            Money::add(
                Money::add($charges['delivery_charge'], $charges['extra_weight_charge']),
                Money::add($charges['cod_charge'], $charges['fragile_charge']),
            ),
            Money::add(
                Money::add($charges['express_charge'], $charges['packaging_charge']),
                Money::add($charges['insurance_charge'], $charges['remote_charge']),
            ),
        );
    }

    /**
     * @param  array<string, mixed>  $charges
     */
    private function reconcileSurchargesTotal(array &$charges, string $targetTotal): void
    {
        $keys = ['remote_charge', 'insurance_charge', 'packaging_charge', 'express_charge', 'fragile_charge'];
        $currentSum = '0.00';
        foreach ($keys as $key) {
            $currentSum = Money::add($currentSum, $charges[$key]);
        }

        if (Money::compare($targetTotal, $currentSum) > 0) {
            $diff = Money::sub($targetTotal, $currentSum);
            $charges['fragile_charge'] = Money::add($charges['fragile_charge'], $diff);
        } elseif (Money::compare($targetTotal, $currentSum) < 0) {
            $remaining = Money::sub($currentSum, $targetTotal);
            foreach ($keys as $key) {
                if (Money::compare($remaining, '0.00') <= 0) {
                    break;
                }
                $available = Money::normalize($charges[$key]);
                if (Money::compare($available, $remaining) >= 0) {
                    $charges[$key] = Money::sub($available, $remaining);
                    $remaining = '0.00';
                } else {
                    $charges[$key] = '0.00';
                    $remaining = Money::sub($remaining, $available);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $charges
     */
    private function reduceChargeComponents(array &$charges, string $reduction): void
    {
        $keys = [
            'delivery_charge',
            'extra_weight_charge',
            'cod_charge',
            'fragile_charge',
            'express_charge',
            'packaging_charge',
            'insurance_charge',
            'remote_charge',
        ];
        $remaining = $reduction;

        foreach ($keys as $key) {
            if (Money::compare($remaining, '0.00') <= 0) {
                break;
            }
            $available = Money::normalize($charges[$key]);
            if (Money::compare($available, $remaining) >= 0) {
                $charges[$key] = Money::sub($available, $remaining);
                $remaining = '0.00';
            } else {
                $charges[$key] = '0.00';
                $remaining = Money::sub($remaining, $available);
            }
        }
    }
}
