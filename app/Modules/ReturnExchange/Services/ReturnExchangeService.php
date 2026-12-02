<?php

namespace App\Modules\ReturnExchange\Services;

use App\Models\User;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Modules\ReturnExchange\Models\ExchangeOrder;
use App\Modules\ReturnExchange\Models\ReturnItem;
use App\Modules\ReturnExchange\Models\ReturnRequest;
use App\Modules\Settlement\Services\SettlementService;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

class ReturnExchangeService
{
    public const RETURNABLE_PARCEL_STATUSES = [
        'Received at Origin Branch',
        'Received at Destination Branch',
        'Delivered',
        'Partial Delivered',
        'Delivery Failed',
        'Reattempt Scheduled',
        'On Hold',
    ];

    public const EXCHANGEABLE_PARCEL_STATUSES = [
        'Delivered',
        'Partial Delivered',
        'Delivery Failed',
        'Received at Destination Branch',
        'Return Requested',
        'Return in Transit',
        'Returned to Merchant',
    ];

    public function __construct(
        private readonly ParcelStateMachine $stateMachine,
        private readonly ParcelBookingService $bookingService,
        private readonly SettlementService $settlementService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestReturn(Parcel $parcel, User $actor, array $data): ReturnRequest
    {
        if (! empty($data['idempotency_key'])) {
            $existing = ReturnRequest::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing->load(['parcel', 'items']);
            }
        }

        return DB::transaction(function () use ($parcel, $actor, $data): ReturnRequest {
            /** @var Parcel $locked */
            $locked = Parcel::query()->with(['charge', 'merchant'])->lockForUpdate()->findOrFail($parcel->id);

            if (! in_array($locked->current_status, self::RETURNABLE_PARCEL_STATUSES, true)) {
                throw new \DomainException("Parcel {$locked->tracking_number} cannot initiate return in status [{$locked->current_status}].");
            }

            $duplicate = ReturnRequest::query()
                ->where('parcel_id', $locked->id)
                ->whereIn('status', ['requested', 'approved', 'in_transit', 'returned_to_branch'])
                ->exists();
            if ($duplicate) {
                throw new \DomainException("An open return request already exists for parcel {$locked->tracking_number}.");
            }

            $returnCharge = $this->resolveDefaultReturnCharge($locked, $data['return_charge'] ?? null, $actor);

            $prefix = 'RET-'.now()->format('Ymd');
            $seq = (int) ReturnRequest::query()->where('return_number', 'like', $prefix.'-%')->count() + 1;
            $retNo = sprintf('%s-%06d', $prefix, $seq);
            while (ReturnRequest::query()->where('return_number', $retNo)->exists()) {
                $seq++;
                $retNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $branchId = (int) ($locked->current_branch_id ?: $locked->origin_branch_id);

            $returnRequest = ReturnRequest::create([
                'company_id' => $locked->company_id,
                'branch_id' => $branchId,
                'parcel_id' => $locked->id,
                'merchant_id' => $locked->merchant_id,
                'customer_id' => $locked->customer_id,
                'requested_by' => $actor->id,
                'return_number' => $retNo,
                'return_type' => $data['return_type'] ?? 'full_return',
                'reason_code' => $data['reason_code'],
                'reason_details' => $data['reason_details'] ?? null,
                'return_charge' => $returnCharge,
                'status' => 'requested',
                'pickup_address' => $data['pickup_address'] ?? $locked->receiver_address,
                'requested_at' => now(),
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if (! empty($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    if (empty($item['item_name'])) {
                        continue;
                    }
                    ReturnItem::create([
                        'return_request_id' => $returnRequest->id,
                        'item_name' => $item['item_name'],
                        'quantity_returned' => max(1, (int) ($item['quantity_returned'] ?? 1)),
                        'condition_status' => $item['condition_status'] ?? 'good',
                        'notes' => $item['notes'] ?? null,
                    ]);
                }
            }

            $this->stateMachine->transition($locked, 'Return Requested', $actor, [
                'branch_id' => $branchId,
                'remarks' => "Return {$retNo} requested ({$returnRequest->reason_code})",
            ]);

            AuditLogger::log('return_requested', 'returns', $returnRequest, null, ['parcel_id' => $locked->id, 'return_charge' => $returnCharge], "Requested return {$retNo}", $actor->id);

            return $returnRequest->load(['parcel', 'items']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function approveReturn(ReturnRequest $returnRequest, User $actor, array $data = []): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $actor, $data): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()->lockForUpdate()->findOrFail($returnRequest->id);
            if ($locked->status !== 'requested') {
                throw new \DomainException('Only requested returns can be approved.');
            }

            $agentId = ! empty($data['assigned_agent_id']) ? (int) $data['assigned_agent_id'] : $locked->assigned_agent_id;
            if ($agentId) {
                $agent = User::query()->findOrFail($agentId);
                if (! $actor->isSuperAdmin() && (int) $agent->company_id !== (int) $locked->company_id) {
                    throw new \DomainException('Assigned reverse-pickup agent must belong to the same company.');
                }
            }

            $charge = isset($data['return_charge']) && $data['return_charge'] !== ''
                ? Money::normalize($data['return_charge'])
                : $locked->return_charge;

            $locked->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'assigned_agent_id' => $agentId,
                'return_charge' => $charge,
                'notes' => $data['notes'] ?? $locked->notes,
            ]);

            AuditLogger::log('return_approved', 'returns', $locked, null, ['status' => 'approved', 'return_charge' => $charge], "Approved return {$locked->return_number}", $actor->id);

            return $locked->fresh();
        });
    }

    public function rejectReturn(ReturnRequest $returnRequest, User $actor, string $reason): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $actor, $reason): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()->lockForUpdate()->findOrFail($returnRequest->id);
            if ($locked->status !== 'requested') {
                throw new \DomainException('Only pending requested returns can be rejected.');
            }

            $locked->update([
                'status' => 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejection_reason' => $reason,
            ]);

            /** @var Parcel $parcel */
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($locked->parcel_id);
            if ($parcel->current_status === 'Return Requested') {
                $this->stateMachine->transition($parcel, 'On Hold', $actor, [
                    'branch_id' => $locked->branch_id,
                    'remarks' => "Return {$locked->return_number} rejected: {$reason}",
                ]);
            }

            AuditLogger::log('return_rejected', 'returns', $locked, null, ['reason' => $reason], "Rejected return {$locked->return_number}", $actor->id);

            return $locked->fresh();
        });
    }

    public function dispatchReturn(ReturnRequest $returnRequest, User $actor, ?string $notes = null): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $actor, $notes): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()->lockForUpdate()->findOrFail($returnRequest->id);
            if ($locked->status !== 'approved') {
                throw new \DomainException('Only approved returns can be dispatched for reverse transit.');
            }

            /** @var Parcel $parcel */
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($locked->parcel_id);
            if ($parcel->current_status === 'Return Requested') {
                $this->stateMachine->transition($parcel, 'Return in Transit', $actor, [
                    'branch_id' => $locked->branch_id,
                    'remarks' => $notes ?: "Reverse transit started for {$locked->return_number}",
                ]);
            }

            $locked->update([
                'status' => 'in_transit',
                'dispatched_at' => now(),
                'notes' => $notes ?? $locked->notes,
            ]);

            return $locked->fresh();
        });
    }

    public function receiveAtBranch(ReturnRequest $returnRequest, User $actor, ?string $notes = null): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $actor, $notes): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()->lockForUpdate()->findOrFail($returnRequest->id);
            if (! in_array($locked->status, ['approved', 'in_transit'], true)) {
                throw new \DomainException('Return must be approved or in transit before branch receiving.');
            }

            /** @var Parcel $parcel */
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($locked->parcel_id);
            if ($parcel->current_status === 'Return Requested') {
                $this->stateMachine->transition($parcel, 'Return in Transit', $actor, [
                    'branch_id' => $locked->branch_id,
                    'remarks' => $notes ?: "Received reverse parcel at branch ({$locked->return_number})",
                ]);
            }

            $locked->update([
                'status' => 'returned_to_branch',
                'dispatched_at' => $locked->dispatched_at ?? now(),
                'notes' => $notes ?? $locked->notes,
            ]);

            return $locked->fresh();
        });
    }

    public function completeReturnToMerchant(ReturnRequest $returnRequest, User $actor, ?string $notes = null): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $actor, $notes): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()->lockForUpdate()->findOrFail($returnRequest->id);
            if (! in_array($locked->status, ['approved', 'in_transit', 'returned_to_branch'], true)) {
                throw new \DomainException('Return is not eligible for final handover to merchant.');
            }

            /** @var Parcel $parcel */
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($locked->parcel_id);
            if ($parcel->current_status !== 'Returned to Merchant') {
                $this->stateMachine->transition($parcel, 'Returned to Merchant', $actor, [
                    'branch_id' => $parcel->origin_branch_id,
                    'remarks' => $notes ?: "Handed back to merchant via {$locked->return_number}",
                ]);
            }

            if ($locked->merchant_id && ! $locked->charge_charged_to_wallet && Money::compare($locked->return_charge, '0.00') > 0) {
                $merchant = Merchant::query()->findOrFail($locked->merchant_id);
                $this->settlementService->postReturnOrExchangeCharge(
                    $merchant,
                    $parcel,
                    'return_charge',
                    $locked->return_charge,
                    "ret-chg:{$locked->id}",
                    "Return service charge for {$parcel->tracking_number} ({$locked->return_number})",
                    $actor,
                );
                $locked->charge_charged_to_wallet = true;
            }

            $locked->update([
                'status' => 'returned_to_merchant',
                'returned_at' => now(),
                'merchant_confirmed_by' => $actor->id,
                'merchant_confirmed_at' => now(),
                'charge_charged_to_wallet' => $locked->charge_charged_to_wallet,
                'notes' => $notes ?? $locked->notes,
            ]);

            AuditLogger::log('return_completed', 'returns', $locked, null, ['return_charge' => $locked->return_charge], "Completed return {$locked->return_number} to merchant", $actor->id);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestExchange(Parcel $originalParcel, User $actor, array $data): ExchangeOrder
    {
        if (! empty($data['idempotency_key'])) {
            $existing = ExchangeOrder::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing->load(['originalParcel', 'replacementParcel']);
            }
        }

        return DB::transaction(function () use ($originalParcel, $actor, $data): ExchangeOrder {
            /** @var Parcel $lockedOrig */
            $lockedOrig = Parcel::query()->lockForUpdate()->findOrFail($originalParcel->id);

            if (! in_array($lockedOrig->current_status, self::EXCHANGEABLE_PARCEL_STATUSES, true)) {
                throw new \DomainException("Parcel {$lockedOrig->tracking_number} is not eligible for exchange in status [{$lockedOrig->current_status}].");
            }

            $dupExchange = ExchangeOrder::query()
                ->where('original_parcel_id', $lockedOrig->id)
                ->whereIn('status', ['requested', 'approved', 'replacement_booked'])
                ->exists();
            if ($dupExchange) {
                throw new \DomainException("An active exchange order already exists for {$lockedOrig->tracking_number}.");
            }

            $returnRequestId = null;
            if (! empty($data['create_return_request']) && in_array($lockedOrig->current_status, self::RETURNABLE_PARCEL_STATUSES, true)) {
                $ret = $this->requestReturn($lockedOrig, $actor, [
                    'return_type' => 'exchange_return',
                    'reason_code' => 'wrong_item',
                    'reason_details' => $data['exchange_reason'],
                ]);
                $returnRequestId = $ret->id;
            }

            $prefix = 'EXC-'.now()->format('Ymd');
            $seq = (int) ExchangeOrder::query()->where('exchange_number', 'like', $prefix.'-%')->count() + 1;
            $excNo = sprintf('%s-%06d', $prefix, $seq);
            while (ExchangeOrder::query()->where('exchange_number', $excNo)->exists()) {
                $seq++;
                $excNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $codDiff = Money::normalize($data['cod_difference_amount'] ?? '0.00');
            if (Money::compare($codDiff, '0.00') < 0) {
                $codDiff = '0.00';
            }

            $exchangeCharge = ($actor->hasRole('Merchant') || $actor->hasRole('Customer'))
                ? '0.00'
                : Money::normalize($data['exchange_charge'] ?? '0.00');

            $exchange = ExchangeOrder::create([
                'company_id' => $lockedOrig->company_id,
                'merchant_id' => $lockedOrig->merchant_id,
                'customer_id' => $lockedOrig->customer_id,
                'return_request_id' => $returnRequestId,
                'original_parcel_id' => $lockedOrig->id,
                'exchange_number' => $excNo,
                'exchange_reason' => $data['exchange_reason'],
                'replacement_description' => $data['replacement_description'],
                'replacement_weight_kg' => $data['replacement_weight_kg'] ?? $lockedOrig->weight_kg,
                'cod_difference_amount' => $codDiff,
                'exchange_charge' => $exchangeCharge,
                'status' => 'requested',
                'created_by' => $actor->id,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            AuditLogger::log('exchange_requested', 'returns', $exchange, null, ['original_parcel_id' => $lockedOrig->id], "Requested exchange {$excNo}", $actor->id);

            return $exchange->load(['originalParcel', 'returnRequest']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function approveAndCreateReplacement(ExchangeOrder $exchange, User $actor, array $data = []): ExchangeOrder
    {
        return DB::transaction(function () use ($exchange, $actor, $data): ExchangeOrder {
            /** @var ExchangeOrder $locked */
            $locked = ExchangeOrder::query()->lockForUpdate()->findOrFail($exchange->id);
            if (! in_array($locked->status, ['requested', 'approved'], true) || $locked->replacement_parcel_id !== null) {
                throw new \DomainException('Replacement parcel can only be generated once for pending/approved exchange orders.');
            }

            /** @var Parcel $orig */
            $orig = Parcel::query()->findOrFail($locked->original_parcel_id);
            $codDiff = Money::normalize($data['cod_difference_amount'] ?? $locked->cod_difference_amount);
            $exchangeFee = Money::normalize($data['exchange_charge'] ?? $locked->exchange_charge);

            $replacementParcel = $this->bookingService->book([
                'company_id' => $orig->company_id,
                'origin_branch_id' => $orig->origin_branch_id,
                'destination_branch_id' => $orig->destination_branch_id,
                'merchant_id' => $orig->merchant_id,
                'booking_type' => 'exchange',
                'payment_type' => Money::compare($codDiff, '0.00') > 0 ? 'cod' : 'merchant_paid',
                'parcel_category' => $orig->parcel_category,
                'sender_name' => $orig->sender_name,
                'sender_phone' => $orig->sender_phone,
                'sender_address' => $orig->sender_address,
                'sender_district_id' => $orig->sender_district_id,
                'receiver_name' => $orig->receiver_name,
                'receiver_phone' => $orig->receiver_phone,
                'receiver_address' => $orig->receiver_address,
                'receiver_division_id' => $orig->receiver_division_id,
                'receiver_district_id' => $orig->receiver_district_id,
                'receiver_upazila_id' => $orig->receiver_upazila_id,
                'receiver_area_id' => $orig->receiver_area_id,
                'product_description' => $locked->replacement_description,
                'weight_kg' => $locked->replacement_weight_kg,
                'cod_amount' => $codDiff,
                'original_parcel_id' => $orig->id,
                'special_instructions' => "Exchange replacement for {$orig->tracking_number} ({$locked->exchange_number})",
            ], $actor, 'exchange');

            if ($orig->merchant_id && Money::compare($exchangeFee, '0.00') > 0) {
                $merchant = Merchant::query()->findOrFail($orig->merchant_id);
                $this->settlementService->postReturnOrExchangeCharge(
                    $merchant,
                    $replacementParcel,
                    'exchange_charge',
                    $exchangeFee,
                    "exc-chg:{$locked->id}",
                    "Exchange fee for {$orig->tracking_number} -> {$replacementParcel->tracking_number}",
                    $actor,
                );
            }

            $locked->update([
                'replacement_parcel_id' => $replacementParcel->id,
                'cod_difference_amount' => $codDiff,
                'exchange_charge' => $exchangeFee,
                'status' => 'replacement_booked',
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            AuditLogger::log('exchange_approved', 'returns', $locked, null, ['replacement_parcel_id' => $replacementParcel->id], "Booked replacement parcel {$replacementParcel->tracking_number}", $actor->id);

            return $locked->fresh(['originalParcel', 'replacementParcel']);
        });
    }

    public function rejectExchange(ExchangeOrder $exchange, User $actor, string $reason): ExchangeOrder
    {
        return DB::transaction(function () use ($exchange, $actor, $reason): ExchangeOrder {
            /** @var ExchangeOrder $locked */
            $locked = ExchangeOrder::query()->lockForUpdate()->findOrFail($exchange->id);
            if ($locked->status !== 'requested') {
                throw new \DomainException('Only requested exchange orders can be rejected.');
            }

            $locked->update([
                'status' => 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'notes' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    public function completeExchange(ExchangeOrder $exchange, User $actor): ExchangeOrder
    {
        return DB::transaction(function () use ($exchange, $actor): ExchangeOrder {
            /** @var ExchangeOrder $locked */
            $locked = ExchangeOrder::query()->lockForUpdate()->findOrFail($exchange->id);
            if ($locked->status !== 'replacement_booked') {
                throw new \DomainException('Exchange must have a booked replacement parcel before completion.');
            }

            $locked->update(['status' => 'completed']);
            AuditLogger::log('exchange_completed', 'returns', $locked, null, ['status' => 'completed'], "Completed exchange {$locked->exchange_number}", $actor->id);

            return $locked->fresh();
        });
    }

    private function resolveDefaultReturnCharge(Parcel $parcel, mixed $explicitCharge, User $actor): string
    {
        if (! $actor->hasAnyRole(['Merchant', 'Customer']) && $explicitCharge !== null && $explicitCharge !== '') {
            $normalized = Money::normalize($explicitCharge);

            return Money::compare($normalized, '0.00') > 0 ? $normalized : '0.00';
        }

        $pct = (float) ($parcel->merchant?->return_charge_percent ?? 0);
        if ($pct <= 0 || ! $parcel->charge) {
            return '0.00';
        }

        return Money::div(
            Money::mul($parcel->charge->delivery_charge, number_format($pct, 2, '.', '')),
            '100.00',
        );
    }
}
