<?php

namespace App\Modules\Settlement\Services;

use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Integration\Services\WebhookService;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Settlement\Models\MerchantSettlement;
use App\Modules\Settlement\Models\MerchantWallet;
use App\Modules\Settlement\Models\MerchantWalletTransaction;
use App\Modules\Settlement\Models\SettlementItem;
use App\Modules\Settlement\Models\SettlementPayment;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SettlementService
{
    public function getOrCreateWallet(Merchant $merchant): MerchantWallet
    {
        $wallet = MerchantWallet::query()->where('merchant_id', $merchant->id)->first();
        if (! $wallet) {
            $wallet = MerchantWallet::create([
                'company_id' => $merchant->company_id,
                'merchant_id' => $merchant->id,
            ]);
        }

        return $wallet;
    }

    /**
     * Post delivered parcel COD credit and delivery/COD fee debits into merchant's immutable wallet ledger.
     */
    public function postDeliveredParcelToWallet(Parcel $parcel, ?DeliveryCollection $collection, ?User $actor = null): void
    {
        if (! $parcel->merchant_id) {
            return;
        }

        DB::transaction(function () use ($parcel, $collection, $actor): void {
            $merchant = Merchant::query()->findOrFail($parcel->merchant_id);
            $wallet = $this->getOrCreateWallet($merchant);
            /** @var MerchantWallet $lockedWallet */
            $lockedWallet = MerchantWallet::query()->lockForUpdate()->findOrFail($wallet->id);

            $collectedCod = $collection ? Money::normalize($collection->collected_amount) : '0.00';
            if (Money::compare($collectedCod, '0.00') > 0) {
                $this->postTransaction($lockedWallet, [
                    'parcel_id' => $parcel->id,
                    'created_by' => $actor?->id,
                    'transaction_type' => 'cod_receivable',
                    'direction' => 'credit',
                    'amount' => $collectedCod,
                    'idempotency_key' => "parcel-cod:{$parcel->id}",
                    'description' => "COD collected for parcel {$parcel->tracking_number}",
                ]);
                $lockedWallet->refresh();
            }

            $charge = $parcel->charge;
            if ($charge && $parcel->payment_type === 'cod') {
                $deliveryAndSurcharges = $this->computeCodParcelDeliveryCharge($parcel);

                if (Money::compare($deliveryAndSurcharges, '0.00') > 0) {
                    $this->postTransaction($lockedWallet, [
                        'parcel_id' => $parcel->id,
                        'created_by' => $actor?->id,
                        'transaction_type' => 'delivery_charge',
                        'direction' => 'debit',
                        'amount' => $deliveryAndSurcharges,
                        'idempotency_key' => "parcel-del:{$parcel->id}",
                        'description' => "Delivery charge for parcel {$parcel->tracking_number}",
                    ]);
                    $lockedWallet->refresh();
                }

                if (Money::compare($charge->cod_charge, '0.00') > 0) {
                    $this->postTransaction($lockedWallet, [
                        'parcel_id' => $parcel->id,
                        'created_by' => $actor?->id,
                        'transaction_type' => 'cod_charge',
                        'direction' => 'debit',
                        'amount' => $charge->cod_charge,
                        'idempotency_key' => "parcel-codfee:{$parcel->id}",
                        'description' => "COD service charge for parcel {$parcel->tracking_number}",
                    ]);
                }
            }
        });
    }

    /**
     * Debit a return or exchange service charge idempotently from the merchant's wallet ledger.
     */
    public function postReturnOrExchangeCharge(
        Merchant $merchant,
        Parcel $parcel,
        string $transactionType,
        string $amount,
        string $idempotencyKey,
        string $description,
        ?User $actor = null,
    ): void {
        $normalized = Money::normalize($amount);
        if (Money::compare($normalized, '0.00') <= 0) {
            return;
        }

        if (! in_array($transactionType, ['return_charge', 'exchange_charge'], true)) {
            throw new \DomainException('Invalid return/exchange wallet charge transaction type.');
        }

        DB::transaction(function () use ($merchant, $parcel, $transactionType, $normalized, $idempotencyKey, $description, $actor): void {
            $wallet = $this->getOrCreateWallet($merchant);
            /** @var MerchantWallet $lockedWallet */
            $lockedWallet = MerchantWallet::query()->lockForUpdate()->findOrFail($wallet->id);

            $this->postTransaction($lockedWallet, [
                'parcel_id' => $parcel->id,
                'created_by' => $actor?->id,
                'transaction_type' => $transactionType,
                'direction' => 'debit',
                'amount' => $normalized,
                'idempotency_key' => $idempotencyKey,
                'description' => $description,
            ]);
        });
    }

    /**
     * Find delivered/partial-delivered parcels for a merchant not yet included in any settlement.
     */
    public function eligibleParcels(Merchant $merchant): Collection
    {
        return Parcel::query()
            ->where('merchant_id', $merchant->id)
            ->whereIn('current_status', ['Delivered', 'Partial Delivered'])
            ->whereNotIn('id', SettlementItem::query()->select('parcel_id'))
            ->with(['charge', 'deliveryCollections'])
            ->orderBy('delivered_at')
            ->get();
    }

    /**
     * Generate a settlement from eligible unsettled parcels, reserving funds from available wallet balance.
     *
     * @param  list<int>  $parcelIds
     * @param  array<string, mixed>  $meta
     */
    public function createSettlement(Merchant $merchant, array $parcelIds, User $actor, array $meta = []): MerchantSettlement
    {
        if (! empty($meta['idempotency_key'])) {
            $existing = MerchantSettlement::query()->where('idempotency_key', $meta['idempotency_key'])->first();
            if ($existing) {
                return $existing->load(['items', 'payments']);
            }
        }

        if ($parcelIds === []) {
            throw new \DomainException('Select at least one delivered parcel to settle.');
        }

        return DB::transaction(function () use ($merchant, $parcelIds, $actor, $meta): MerchantSettlement {
            $wallet = $this->getOrCreateWallet($merchant);
            /** @var MerchantWallet $lockedWallet */
            $lockedWallet = MerchantWallet::query()->lockForUpdate()->findOrFail($wallet->id);

            $uniqueIds = array_values(array_unique(array_map('intval', $parcelIds)));

            if (SettlementItem::query()->whereIn('parcel_id', $uniqueIds)->exists()) {
                throw new \DomainException('One or more selected parcels are already included in an existing settlement.');
            }

            $parcels = Parcel::query()
                ->where('merchant_id', $merchant->id)
                ->whereIn('id', $uniqueIds)
                ->whereIn('current_status', ['Delivered', 'Partial Delivered'])
                ->with(['charge', 'deliveryCollections'])
                ->lockForUpdate()
                ->get();

            if ($parcels->count() !== count($uniqueIds)) {
                throw new \DomainException('All settlement parcels must belong to this merchant and be delivered.');
            }

            $totalCod = '0.00';
            $totalDelivery = '0.00';
            $totalCodFee = '0.00';
            $totalOther = '0.00';
            $itemRows = [];

            foreach ($parcels as $parcel) {
                $collected = $parcel->deliveryCollections->first()?->collected_amount ?? '0.00';
                $charge = $parcel->charge;
                $delCharge = '0.00';
                $codFee = '0.00';

                if ($charge && $parcel->payment_type === 'cod') {
                    $delCharge = $this->computeCodParcelDeliveryCharge($parcel);
                    $codFee = Money::normalize($charge->cod_charge);
                }

                $netItem = Money::sub($collected, Money::add($delCharge, $codFee));

                $totalCod = Money::add($totalCod, $collected);
                $totalDelivery = Money::add($totalDelivery, $delCharge);
                $totalCodFee = Money::add($totalCodFee, $codFee);

                $itemRows[] = [
                    'parcel_id' => $parcel->id,
                    'cod_amount' => Money::normalize($collected),
                    'delivery_charge' => Money::normalize($delCharge),
                    'cod_charge' => Money::normalize($codFee),
                    'other_charges' => '0.00',
                    'net_amount' => $netItem,
                ];
            }

            $adjustments = Money::normalize($meta['adjustments'] ?? '0.00');
            $netPayable = Money::add(
                Money::sub($totalCod, Money::add($totalDelivery, Money::add($totalCodFee, $totalOther))),
                $adjustments,
            );

            if (Money::compare($netPayable, '0.00') <= 0) {
                throw new \DomainException('Net settlement payable must be greater than zero.');
            }

            if (Money::compare($netPayable, $lockedWallet->available_balance) > 0) {
                throw new \DomainException("Settlement payable ({$netPayable}) cannot exceed merchant available wallet balance ({$lockedWallet->available_balance}).");
            }

            $prefix = 'STL-'.now()->format('Ymd');
            $seq = (int) MerchantSettlement::query()->where('settlement_number', 'like', $prefix.'-%')->count() + 1;
            $stlNo = sprintf('%s-%06d', $prefix, $seq);
            while (MerchantSettlement::query()->where('settlement_number', $stlNo)->exists()) {
                $seq++;
                $stlNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $settlement = MerchantSettlement::create([
                'company_id' => $merchant->company_id,
                'merchant_id' => $merchant->id,
                'branch_id' => $merchant->assigned_branch_id,
                'settlement_number' => $stlNo,
                'cycle' => $meta['cycle'] ?? ($merchant->settlement_cycle ?: 'weekly'),
                'period_start' => $meta['period_start'] ?? null,
                'period_end' => $meta['period_end'] ?? null,
                'total_cod' => $totalCod,
                'delivery_charges' => $totalDelivery,
                'cod_charges' => $totalCodFee,
                'other_charges' => $totalOther,
                'adjustments' => $adjustments,
                'net_payable' => $netPayable,
                'paid_amount' => '0.00',
                'remaining_amount' => $netPayable,
                'payment_method' => $meta['payment_method'] ?? (($merchant->mobile_banking_provider && $merchant->mobile_banking_provider !== 'none') ? $merchant->mobile_banking_provider : 'bank_transfer'),
                'status' => 'pending_approval',
                'created_by' => $actor->id,
                'idempotency_key' => $meta['idempotency_key'] ?? null,
                'notes' => $meta['notes'] ?? null,
            ]);

            foreach ($itemRows as $row) {
                SettlementItem::create(array_merge($row, [
                    'merchant_settlement_id' => $settlement->id,
                ]));
            }

            // Reserve from available balance into pending settlement balance
            $lockedWallet->update([
                'available_balance' => Money::sub($lockedWallet->available_balance, $netPayable),
                'pending_settlement_balance' => Money::add($lockedWallet->pending_settlement_balance, $netPayable),
                'last_transaction_at' => now(),
            ]);

            AuditLogger::log('settlement_created', 'settlements', $settlement, null, ['net_payable' => $netPayable], "Generated settlement {$stlNo} for {$merchant->business_name}", $actor->id);

            return $settlement->load(['items', 'merchant']);
        });
    }

    public function approve(MerchantSettlement $settlement, User $actor): MerchantSettlement
    {
        return DB::transaction(function () use ($settlement, $actor): MerchantSettlement {
            /** @var MerchantSettlement $locked */
            $locked = MerchantSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status !== 'pending_approval') {
                throw new \DomainException('Only pending approval settlements can be approved.');
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            AuditLogger::log('settlement_approved', 'settlements', $locked, null, ['status' => 'approved'], "Approved settlement {$locked->settlement_number}", $actor->id);

            return $locked->fresh();
        });
    }

    public function reject(MerchantSettlement $settlement, User $actor, string $reason): MerchantSettlement
    {
        return DB::transaction(function () use ($settlement, $actor, $reason): MerchantSettlement {
            /** @var MerchantSettlement $locked */
            $locked = MerchantSettlement::query()->lockForUpdate()->findOrFail($settlement->id);
            if ($locked->status !== 'pending_approval') {
                throw new \DomainException('Only pending approval settlements can be rejected.');
            }

            /** @var MerchantWallet $wallet */
            $wallet = MerchantWallet::query()->where('merchant_id', $locked->merchant_id)->lockForUpdate()->firstOrFail();

            $wallet->update([
                'available_balance' => Money::add($wallet->available_balance, $locked->net_payable),
                'pending_settlement_balance' => Money::sub($wallet->pending_settlement_balance, $locked->net_payable),
            ]);

            SettlementItem::query()->where('merchant_settlement_id', $locked->id)->delete();

            $locked->update([
                'status' => 'rejected',
                'notes' => $reason,
            ]);

            AuditLogger::log('settlement_rejected', 'settlements', $locked, null, ['reason' => $reason], "Rejected settlement {$locked->settlement_number}", $actor->id);

            return $locked->fresh();
        });
    }

    /**
     * Record a partial or full payment against an approved settlement.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordPayment(MerchantSettlement $settlement, User $actor, array $data): SettlementPayment
    {
        if (! empty($data['idempotency_key'])) {
            $existing = SettlementPayment::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
        }

        $payment = DB::transaction(function () use ($settlement, $actor, $data): SettlementPayment {
            /** @var MerchantSettlement $locked */
            $locked = MerchantSettlement::query()->lockForUpdate()->findOrFail($settlement->id);

            if (! in_array($locked->status, ['approved', 'partially_paid'], true)) {
                throw new \DomainException('Payments can only be recorded against approved or partially paid settlements.');
            }

            $amount = Money::normalize($data['amount']);
            if (Money::compare($amount, '0.00') <= 0) {
                throw new \DomainException('Payment amount must be positive.');
            }

            if (Money::compare($amount, $locked->remaining_amount) > 0) {
                throw new \DomainException("Payment amount ({$amount}) cannot exceed remaining settlement balance ({$locked->remaining_amount}).");
            }

            /** @var MerchantWallet $wallet */
            $wallet = MerchantWallet::query()->where('merchant_id', $locked->merchant_id)->lockForUpdate()->firstOrFail();

            $prefix = 'PAY-'.now()->format('Ymd');
            $seq = (int) SettlementPayment::query()->where('payment_number', 'like', $prefix.'-%')->count() + 1;
            $payNo = sprintf('%s-%06d', $prefix, $seq);
            while (SettlementPayment::query()->where('payment_number', $payNo)->exists()) {
                $seq++;
                $payNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $payment = SettlementPayment::create([
                'merchant_settlement_id' => $locked->id,
                'payment_number' => $payNo,
                'amount' => $amount,
                'payment_method' => $data['payment_method'] ?? $locked->payment_method,
                'payment_reference' => $data['payment_reference'],
                'paid_by' => $actor->id,
                'verified_by' => $actor->id,
                'paid_at' => now(),
                'verified_at' => now(),
                'status' => 'verified',
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $newPaid = Money::add($locked->paid_amount, $amount);
            $newRemaining = Money::sub($locked->remaining_amount, $amount);
            $isComplete = Money::compare($newRemaining, '0.00') === 0;

            $locked->update([
                'paid_amount' => $newPaid,
                'remaining_amount' => $newRemaining,
                'payment_reference' => $data['payment_reference'],
                'paid_by' => $actor->id,
                'payment_date' => now(),
                'completed_at' => $isComplete ? now() : null,
                'status' => $isComplete ? 'completed' : 'partially_paid',
            ]);

            // Record immutable debit payment ledger entry and reduce pending settlement balance
            $wallet->update([
                'pending_settlement_balance' => Money::sub($wallet->pending_settlement_balance, $amount),
                'total_settled' => Money::add($wallet->total_settled, $amount),
                'last_transaction_at' => now(),
            ]);

            $this->postTransaction($wallet->fresh(), [
                'merchant_settlement_id' => $locked->id,
                'created_by' => $actor->id,
                'transaction_type' => 'payment',
                'direction' => 'debit',
                'amount' => $amount,
                'idempotency_key' => "stl-pay:{$payment->id}",
                'description' => "Settlement payout {$payNo} (Ref: {$data['payment_reference']}) for {$locked->settlement_number}",
                'skip_available_balance_mutation' => true,
            ]);

            AuditLogger::log('settlement_payment_recorded', 'settlements', $locked, null, ['payment_number' => $payNo, 'amount' => $amount], "Paid {$amount} via {$payment->payment_method}", $actor->id);

            if (Schema::hasTable('accounts') && Schema::hasTable('journal_entries')) {
                app(AccountingService::class)->recordSettlementPaymentAccounting($locked, $payment, $actor);
            }

            return $payment;
        });

        $stlFresh = $settlement->fresh();
        if ($stlFresh && $stlFresh->status === 'completed') {
            app(WebhookService::class)->dispatchMerchantEvent(
                $stlFresh->company_id,
                (int) $stlFresh->merchant_id,
                'settlement.completed',
                [
                    'settlement_number' => $stlFresh->settlement_number,
                    'net_payable' => $stlFresh->net_payable,
                    'paid_amount' => $stlFresh->paid_amount,
                    'payment_number' => $payment->payment_number,
                ],
            );
        }

        return $payment;
    }

    /**
     * Reverse a completed/partially paid settlement without modifying historical payment records.
     */
    public function reverseSettlement(MerchantSettlement $settlement, User $actor, string $reason): MerchantSettlement
    {
        return DB::transaction(function () use ($settlement, $actor, $reason): MerchantSettlement {
            /** @var MerchantSettlement $locked */
            $locked = MerchantSettlement::query()->lockForUpdate()->findOrFail($settlement->id);

            if (! in_array($locked->status, ['completed', 'partially_paid', 'approved'], true)) {
                throw new \DomainException('Settlement cannot be reversed in its current status.');
            }

            /** @var MerchantWallet $wallet */
            $wallet = MerchantWallet::query()->where('merchant_id', $locked->merchant_id)->lockForUpdate()->firstOrFail();

            if (Money::compare($locked->remaining_amount, '0.00') > 0) {
                $wallet->update([
                    'pending_settlement_balance' => Money::sub($wallet->pending_settlement_balance, $locked->remaining_amount),
                    'available_balance' => Money::add($wallet->available_balance, $locked->remaining_amount),
                ]);
            }

            if (Money::compare($locked->paid_amount, '0.00') > 0) {
                $wallet->update([
                    'total_settled' => Money::sub($wallet->total_settled, $locked->paid_amount),
                ]);
                $this->postTransaction($wallet->fresh(), [
                    'merchant_settlement_id' => $locked->id,
                    'created_by' => $actor->id,
                    'transaction_type' => 'reversal',
                    'direction' => 'credit',
                    'amount' => $locked->paid_amount,
                    'idempotency_key' => "stl-rev:{$locked->id}",
                    'description' => "Reversal of settlement {$locked->settlement_number}: {$reason}",
                ]);
            }

            $locked->update([
                'status' => 'reversed',
                'notes' => trim(($locked->notes ? $locked->notes.' | ' : '')."Reversed: {$reason}"),
            ]);

            AuditLogger::log('settlement_reversed', 'settlements', $locked, null, ['reason' => $reason], "Reversed settlement {$locked->settlement_number}", $actor->id);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function postTransaction(MerchantWallet $wallet, array $data): MerchantWalletTransaction
    {
        if (! empty($data['idempotency_key'])) {
            $existing = MerchantWalletTransaction::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
        }

        $amount = Money::normalize($data['amount']);
        $isCredit = $data['direction'] === 'credit';
        $skipAvail = ! empty($data['skip_available_balance_mutation']);

        $newAvail = $wallet->available_balance;
        if (! $skipAvail) {
            $newAvail = $isCredit
                ? Money::add($wallet->available_balance, $amount)
                : Money::sub($wallet->available_balance, $amount);

            $updates = [
                'available_balance' => $newAvail,
                'last_transaction_at' => now(),
            ];

            if ($isCredit && $data['transaction_type'] === 'cod_receivable') {
                $updates['total_cod_credited'] = Money::add($wallet->total_cod_credited, $amount);
            }
            if (! $isCredit && in_array($data['transaction_type'], ['delivery_charge', 'cod_charge', 'return_charge', 'exchange_charge', 'other_charge'], true)) {
                $updates['total_charges_debited'] = Money::add($wallet->total_charges_debited, $amount);
            }

            $wallet->update($updates);
        }

        $prefix = 'WTX-'.now()->format('Ymd');
        $seq = (int) MerchantWalletTransaction::query()->where('transaction_number', 'like', $prefix.'-%')->count() + 1;
        $txNo = sprintf('%s-%06d', $prefix, $seq);
        while (MerchantWalletTransaction::query()->where('transaction_number', $txNo)->exists()) {
            $seq++;
            $txNo = sprintf('%s-%06d', $prefix, $seq);
        }

        return MerchantWalletTransaction::create([
            'company_id' => $wallet->company_id,
            'merchant_wallet_id' => $wallet->id,
            'merchant_id' => $wallet->merchant_id,
            'parcel_id' => $data['parcel_id'] ?? null,
            'merchant_settlement_id' => $data['merchant_settlement_id'] ?? null,
            'created_by' => $data['created_by'] ?? null,
            'transaction_number' => $txNo,
            'transaction_type' => $data['transaction_type'],
            'direction' => $data['direction'],
            'amount' => $amount,
            'balance_after' => $newAvail,
            'idempotency_key' => $data['idempotency_key'] ?? null,
            'description' => $data['description'],
            'created_at' => now(),
        ]);
    }

    private function computeCodParcelDeliveryCharge(Parcel $parcel): string
    {
        $charge = $parcel->charge;
        if (! $charge) {
            return '0.00';
        }

        $gross = Money::add(
            Money::add($charge->delivery_charge, $charge->extra_weight_charge),
            Money::add(
                Money::add($charge->fragile_charge, $charge->express_charge),
                Money::add($charge->packaging_charge, Money::add($charge->insurance_charge, $charge->remote_charge)),
            ),
        );

        $net = Money::sub($gross, $charge->discount_amount);

        return Money::compare($net, '0.00') > 0 ? $net : '0.00';
    }
}
