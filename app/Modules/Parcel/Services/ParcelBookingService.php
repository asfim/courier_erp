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
            $charges = $this->estimator->calculate(array_merge($payload, ['company_id' => $companyId]), $merchant);

            if (! empty($payload['promo_code']) && ! ($charges['promo_valid'] ?? false)) {
                throw new \DomainException((string) ($charges['promo_message'] ?? 'Promo code is invalid or expired.'));
            }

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
            $locked = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
            $merchant = $locked->merchant;

            $locked->update([
                'destination_branch_id' => $payload['destination_branch_id'] ?? $locked->destination_branch_id,
                'invoice_number' => $payload['invoice_number'] ?? $locked->invoice_number,
                'parcel_category' => $payload['parcel_category'] ?? $locked->parcel_category,
                'booking_type' => $payload['booking_type'] ?? $locked->booking_type,
                'payment_type' => $payload['payment_type'] ?? $locked->payment_type,
                'sender_name' => $payload['sender_name'],
                'sender_phone' => $payload['sender_phone'],
                'sender_alt_phone' => $payload['sender_alt_phone'] ?? null,
                'sender_address' => $payload['sender_address'],
                'receiver_name' => $payload['receiver_name'],
                'receiver_phone' => $payload['receiver_phone'],
                'receiver_alt_phone' => $payload['receiver_alt_phone'] ?? null,
                'receiver_address' => $payload['receiver_address'],
                'receiver_division_id' => $payload['receiver_division_id'] ?? $locked->receiver_division_id,
                'receiver_district_id' => $payload['receiver_district_id'] ?? $locked->receiver_district_id,
                'receiver_upazila_id' => $payload['receiver_upazila_id'] ?? $locked->receiver_upazila_id,
                'receiver_area_id' => $payload['receiver_area_id'] ?? $locked->receiver_area_id,
                'receiver_landmark' => $payload['receiver_landmark'] ?? null,
                'product_description' => $payload['product_description'],
                'quantity' => (int) ($payload['quantity'] ?? $locked->quantity),
                'weight_kg' => $payload['weight_kg'] ?? $locked->weight_kg,
                'product_value' => $payload['product_value'] ?? $locked->product_value,
                'cod_amount' => ($payload['payment_type'] ?? $locked->payment_type) === 'cod' ? ($payload['cod_amount'] ?? '0.00') : '0.00',
                'is_fragile' => ! empty($payload['is_fragile']),
                'special_instructions' => $payload['special_instructions'] ?? null,
            ]);

            $pricingInput = array_merge(
                $locked->toArray(),
                Arr::only($payload, ['promo_code', 'packaging_required', 'insurance_required', 'discount_amount']),
            );
            $charges = $this->estimator->calculate($pricingInput, $merchant);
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
}
