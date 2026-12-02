<?php

namespace App\Modules\Cod\Services;

use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Cod\Models\BranchCashDeposit;
use App\Modules\Cod\Models\CodAdjustment;
use App\Modules\Cod\Models\CodCollection;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Settlement\Services\SettlementService;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CodReconciliationService
{
    public function __construct(
        private readonly SettlementService $settlementService,
    ) {}

    public function recordFromDelivery(
        Parcel $parcel,
        DeliveryAssignment $assignment,
        ?DeliveryCollection $deliveryCollection,
        ?User $actor = null,
    ): ?CodCollection {
        if (! Schema::hasTable('cod_collections')) {
            return null;
        }

        $cod = null;

        if ($deliveryCollection && Money::compare($deliveryCollection->collected_amount, '0.00') > 0) {
            $existing = CodCollection::query()->where('parcel_id', $parcel->id)->lockForUpdate()->first();
            if ($existing) {
                $cod = $existing;
            } else {
                $prefix = 'COD-'.now()->format('Ymd');
                $seq = (int) CodCollection::query()->where('collection_number', 'like', $prefix.'-%')->count() + 1;
                $codNo = sprintf('%s-%06d', $prefix, $seq);
                while (CodCollection::query()->where('collection_number', $codNo)->exists()) {
                    $seq++;
                    $codNo = sprintf('%s-%06d', $prefix, $seq);
                }

                $cod = CodCollection::create([
                    'company_id' => $parcel->company_id,
                    'branch_id' => $assignment->branch_id,
                    'parcel_id' => $parcel->id,
                    'merchant_id' => $parcel->merchant_id,
                    'delivery_assignment_id' => $assignment->id,
                    'delivery_collection_id' => $deliveryCollection->id,
                    'delivery_agent_id' => $assignment->delivery_agent_id,
                    'collection_number' => $codNo,
                    'expected_amount' => $deliveryCollection->expected_cod_amount,
                    'collected_amount' => $deliveryCollection->collected_amount,
                    'collection_type' => $deliveryCollection->collection_type,
                    'reconciliation_status' => 'pending_deposit',
                    'collected_at' => $deliveryCollection->collected_at ?? now(),
                ]);
            }
        }

        if ($parcel->merchant_id && Schema::hasTable('merchant_wallets')) {
            $this->settlementService->postDeliveredParcelToWallet($parcel, $deliveryCollection, $actor);
        }

        if (Schema::hasTable('accounts') && Schema::hasTable('journal_entries')) {
            app(AccountingService::class)->recordDeliveredParcelAccounting($parcel, $deliveryCollection, $actor);
        }

        return $cod;
    }

    /**
     * Delivery agent submits held COD cash collections as a branch deposit.
     *
     * @param  list<int>  $codCollectionIds
     */
    public function submitDeposit(
        User $agent,
        int $branchId,
        array $codCollectionIds,
        string $declaredAmount,
        ?string $reference = null,
        ?string $notes = null,
        ?string $idempotencyKey = null,
    ): BranchCashDeposit {
        if ($idempotencyKey) {
            $existing = BranchCashDeposit::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        if ($codCollectionIds === []) {
            throw new \DomainException('Select at least one COD collection to include in the cash deposit.');
        }

        return DB::transaction(function () use ($agent, $branchId, $codCollectionIds, $declaredAmount, $reference, $notes, $idempotencyKey): BranchCashDeposit {
            $collections = CodCollection::query()
                ->whereIn('id', array_unique($codCollectionIds))
                ->where('delivery_agent_id', $agent->id)
                ->lockForUpdate()
                ->get();

            if ($collections->count() !== count(array_unique($codCollectionIds))) {
                throw new \DomainException('One or more selected COD collections are invalid or belong to another agent.');
            }

            $sum = '0.00';
            foreach ($collections as $col) {
                if ($col->reconciliation_status !== 'pending_deposit' || $col->branch_cash_deposit_id !== null) {
                    throw new \DomainException("COD collection {$col->collection_number} has already been submitted or reconciled.");
                }
                $sum = Money::add($sum, $col->collected_amount);
            }

            $declared = Money::normalize($declaredAmount);
            if (Money::compare($declared, '0.00') <= 0) {
                throw new \DomainException('Declared deposit amount must be greater than zero.');
            }

            $prefix = 'DEP-'.now()->format('Ymd');
            $seq = (int) BranchCashDeposit::query()->where('deposit_number', 'like', $prefix.'-%')->count() + 1;
            $depNo = sprintf('%s-%06d', $prefix, $seq);
            while (BranchCashDeposit::query()->where('deposit_number', $depNo)->exists()) {
                $seq++;
                $depNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $deposit = BranchCashDeposit::create([
                'company_id' => $agent->company_id,
                'branch_id' => $branchId,
                'delivery_agent_id' => $agent->id,
                'deposit_number' => $depNo,
                'declared_amount' => $declared,
                'discrepancy_amount' => Money::sub($declared, $sum),
                'payment_reference' => $reference,
                'status' => 'submitted',
                'idempotency_key' => $idempotencyKey,
                'submitted_at' => now(),
                'notes' => $notes,
            ]);

            foreach ($collections as $col) {
                $col->update([
                    'branch_cash_deposit_id' => $deposit->id,
                    'reconciliation_status' => 'deposited',
                ]);

                if ($col->delivery_collection_id) {
                    DeliveryCollection::query()->where('id', $col->delivery_collection_id)->update(['status' => 'submitted']);
                }
            }

            AuditLogger::log('cash_deposit_submitted', 'cod', $deposit, null, ['declared_amount' => $declared, 'count' => $collections->count()], "Agent {$agent->name} submitted deposit {$depNo}", $agent->id);

            return $deposit->load('codCollections');
        });
    }

    public function verifyDeposit(
        BranchCashDeposit $deposit,
        User $verifier,
        string $verifiedAmount,
        bool $approved = true,
        ?string $notes = null,
    ): BranchCashDeposit {
        return DB::transaction(function () use ($deposit, $verifier, $verifiedAmount, $approved, $notes): BranchCashDeposit {
            /** @var BranchCashDeposit $locked */
            $locked = BranchCashDeposit::query()->with('codCollections')->lockForUpdate()->findOrFail($deposit->id);

            if ($locked->status !== 'submitted') {
                throw new \DomainException('Only submitted cash deposits can be verified or rejected.');
            }

            $verified = Money::normalize($verifiedAmount);

            if ($approved) {
                $discrepancy = Money::sub($verified, $locked->declared_amount);
                $locked->update([
                    'received_by' => $verifier->id,
                    'verified_by' => $verifier->id,
                    'verified_amount' => $verified,
                    'discrepancy_amount' => $discrepancy,
                    'status' => 'verified',
                    'verified_at' => now(),
                    'notes' => $notes ?? $locked->notes,
                ]);

                $expectedSum = '0.00';
                foreach ($locked->codCollections as $col) {
                    $expectedSum = Money::add($expectedSum, $col->collected_amount);
                    $col->update([
                        'reconciliation_status' => 'reconciled',
                        'reconciled_by' => $verifier->id,
                        'reconciled_at' => now(),
                    ]);

                    if ($col->delivery_collection_id) {
                        DeliveryCollection::query()->where('id', $col->delivery_collection_id)->update(['status' => 'verified']);
                    }
                }

                if (Schema::hasTable('accounts') && Schema::hasTable('journal_entries')) {
                    app(AccountingService::class)->recordCashDepositVerificationAccounting($locked->fresh(), $expectedSum, $verifier);
                }
            } else {
                $locked->update([
                    'verified_by' => $verifier->id,
                    'status' => 'rejected',
                    'verified_at' => now(),
                    'notes' => $notes ?? 'Deposit rejected during verification',
                ]);

                foreach ($locked->codCollections as $col) {
                    $col->update([
                        'branch_cash_deposit_id' => null,
                        'reconciliation_status' => 'pending_deposit',
                    ]);
                    if ($col->delivery_collection_id) {
                        DeliveryCollection::query()->where('id', $col->delivery_collection_id)->update(['status' => 'held_by_agent']);
                    }
                }
            }

            AuditLogger::log('cash_deposit_verified', 'cod', $locked, null, ['status' => $locked->status, 'verified_amount' => $verified], "Cash deposit {$locked->deposit_number} marked {$locked->status}", $verifier->id);

            return $locked->fresh('codCollections');
        });
    }

    public function adjustCod(CodCollection $cod, string $type, string $amount, string $reason, User $actor): CodAdjustment
    {
        return DB::transaction(function () use ($cod, $type, $amount, $reason, $actor): CodAdjustment {
            /** @var CodCollection $locked */
            $locked = CodCollection::query()->lockForUpdate()->findOrFail($cod->id);
            $adjAmount = Money::normalize($amount);

            $adjustment = CodAdjustment::create([
                'company_id' => $locked->company_id,
                'cod_collection_id' => $locked->id,
                'adjustment_type' => $type,
                'amount' => $adjAmount,
                'reason' => $reason,
                'created_by' => $actor->id,
                'approved_by' => $actor->id,
                'status' => 'approved',
            ]);

            $delta = in_array($type, ['shortage', 'refund'], true) ? Money::sub('0.00', $adjAmount) : $adjAmount;
            $locked->update([
                'adjusted_amount' => Money::add($locked->adjusted_amount, $delta),
                'reconciliation_status' => $type === 'refund' ? 'refunded' : 'adjusted',
            ]);

            AuditLogger::log('cod_adjusted', 'cod', $locked, null, ['type' => $type, 'amount' => $adjAmount], $reason, $actor->id);

            return $adjustment;
        });
    }
}
