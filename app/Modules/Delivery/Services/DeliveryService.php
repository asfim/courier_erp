<?php

namespace App\Modules\Delivery\Services;

use App\Models\User;
use App\Modules\Cod\Services\CodReconciliationService;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Models\DeliveryAttempt;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Delivery\Models\ProofOfDelivery;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DeliveryService
{
    public function __construct(
        private readonly ParcelStateMachine $stateMachine,
        private readonly CodReconciliationService $codReconciliationService,
    ) {}

    /**
     * Assign or reassign a parcel to a Delivery Man and generate a hashed 6-digit Customer Delivery OTP.
     *
     * @param  array<string, mixed>  $meta
     * @return array{assignment: DeliveryAssignment, otp: string}
     */
    public function assign(Parcel $parcel, User $agent, User $actor, array $meta = []): array
    {
        if (! $agent->hasRole('Delivery Man')) {
            throw new \DomainException('Selected user does not hold the Delivery Man role.');
        }

        return DB::transaction(function () use ($parcel, $agent, $actor, $meta): array {
            /** @var Parcel $lockedParcel */
            $lockedParcel = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);

            $assignableStatuses = [
                'Received at Origin Branch',
                'Received at Destination Hub',
                'Received at Destination Branch',
                'Reattempt Scheduled',
                'Delivery Assigned',
            ];

            if (! in_array($lockedParcel->current_status, $assignableStatuses, true)) {
                throw new \DomainException("Parcel {$lockedParcel->tracking_number} cannot be assigned for delivery in status [{$lockedParcel->current_status}].");
            }

            if ((int) $agent->company_id !== (int) $lockedParcel->company_id) {
                throw new \DomainException('Delivery agent must belong to the same company as the parcel.');
            }

            // Deactivate prior active assignments on reassignment
            DeliveryAssignment::query()
                ->where('parcel_id', $lockedParcel->id)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'status' => 'reassigned',
                ]);

            $prefix = 'DLV-'.now()->format('Ymd');
            $seq = (int) DeliveryAssignment::query()->where('assignment_number', 'like', $prefix.'-%')->count() + 1;
            $dlvNo = sprintf('%s-%06d', $prefix, $seq);
            while (DeliveryAssignment::query()->where('assignment_number', $dlvNo)->exists()) {
                $seq++;
                $dlvNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $plainOtp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $branchId = (int) ($meta['branch_id'] ?? $lockedParcel->destination_branch_id ?? $lockedParcel->current_branch_id ?? $lockedParcel->origin_branch_id);

            $assignment = DeliveryAssignment::create([
                'company_id' => $lockedParcel->company_id,
                'branch_id' => $branchId,
                'parcel_id' => $lockedParcel->id,
                'delivery_agent_id' => $agent->id,
                'assigned_by' => $actor->id,
                'assignment_number' => $dlvNo,
                'route_name' => $meta['route_name'] ?? null,
                'delivery_area' => $meta['delivery_area'] ?? $lockedParcel->receiverArea?->name,
                'scheduled_date' => $meta['scheduled_date'] ?? now()->toDateString(),
                'attempt_count' => 0,
                'is_active' => true,
                'status' => 'assigned',
                'otp_hash' => Hash::make($plainOtp),
                'otp_issued_at' => now(),
                'delivery_commission' => $meta['delivery_commission'] ?? '0.00',
                'notes' => $meta['notes'] ?? null,
            ]);

            if ($lockedParcel->current_status !== 'Delivery Assigned') {
                $this->stateMachine->transition($lockedParcel, 'Delivery Assigned', $actor, [
                    'branch_id' => $branchId,
                    'remarks' => "Assigned to Delivery Man {$agent->name} ({$dlvNo})",
                ]);
            }

            AuditLogger::log(
                'delivery_assigned',
                'deliveries',
                $assignment,
                null,
                ['parcel_id' => $lockedParcel->id, 'delivery_agent_id' => $agent->id],
                "Assigned {$lockedParcel->tracking_number} to {$agent->name}",
                $actor->id,
            );

            return ['assignment' => $assignment, 'otp' => $plainOtp];
        });
    }

    /**
     * Bulk assign multiple parcels to a single Delivery Man.
     *
     * @param  list<int>  $parcelIds
     * @param  array<string, mixed>  $meta
     * @return list<array{tracking_number: string, assignment_number: string, otp: string}>
     */
    public function bulkAssign(array $parcelIds, User $agent, User $actor, array $meta = []): array
    {
        return DB::transaction(function () use ($parcelIds, $agent, $actor, $meta): array {
            $results = [];
            $parcels = Parcel::query()->whereIn('id', array_unique($parcelIds))->get();

            foreach ($parcels as $parcel) {
                $res = $this->assign($parcel, $agent, $actor, $meta);
                $results[] = [
                    'tracking_number' => $parcel->tracking_number,
                    'assignment_number' => $res['assignment']->assignment_number,
                    'otp' => $res['otp'],
                ];
            }

            return $results;
        });
    }

    public function markOutForDelivery(DeliveryAssignment $assignment, User $actor): DeliveryAssignment
    {
        return DB::transaction(function () use ($assignment, $actor): DeliveryAssignment {
            /** @var DeliveryAssignment $locked */
            $locked = DeliveryAssignment::query()->with('parcel')->lockForUpdate()->findOrFail($assignment->id);

            if (! $locked->is_active || ! in_array($locked->status, ['assigned', 'reattempt_scheduled'], true)) {
                throw new \DomainException('Delivery assignment is not ready to go Out for Delivery.');
            }

            $locked->update([
                'status' => 'out_for_delivery',
                'out_for_delivery_at' => now(),
            ]);

            $this->stateMachine->transition($locked->parcel, 'Out for Delivery', $actor, [
                'branch_id' => $locked->branch_id,
                'remarks' => "Out for delivery ({$locked->assignment_number})",
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Confirm Delivered or Partial Delivered with OTP verification, Proof of Delivery, GPS, and COD collection.
     *
     * @param  array<string, mixed>  $data
     */
    public function confirmDelivery(DeliveryAssignment $assignment, User $actor, array $data): ProofOfDelivery
    {
        return DB::transaction(function () use ($assignment, $actor, $data): ProofOfDelivery {
            /** @var DeliveryAssignment $locked */
            $locked = DeliveryAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            /** @var Parcel $parcel */
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($locked->parcel_id);

            if (! $locked->is_active || $locked->status !== 'out_for_delivery' || $parcel->current_status !== 'Out for Delivery') {
                throw new \DomainException('A parcel must be assigned and Out for Delivery before delivery confirmation.');
            }

            if (ProofOfDelivery::query()->where('delivery_assignment_id', $locked->id)->exists()) {
                throw new \DomainException('Proof of delivery has already been recorded for this assignment.');
            }

            if ($locked->otp_hash) {
                $inputOtp = trim((string) ($data['otp'] ?? ''));
                if ($inputOtp === '' || ! Hash::check($inputOtp, $locked->otp_hash)) {
                    throw new \DomainException('Invalid customer delivery OTP.');
                }
            }

            $outcome = ($data['outcome'] ?? 'delivered') === 'partial_delivered' ? 'partial_delivered' : 'delivered';
            $targetStatus = $outcome === 'partial_delivered' ? 'Partial Delivered' : 'Delivered';

            $attemptNumber = $locked->attempt_count + 1;
            $commission = Money::normalize($data['delivery_commission'] ?? $locked->delivery_commission ?? '0.00');

            // Record COD collection safely without duplicate collection
            $createdCollection = null;
            if ($parcel->payment_type === 'cod' && Money::compare($parcel->cod_amount, '0.00') > 0) {
                $existingCollection = DeliveryCollection::query()->where('parcel_id', $parcel->id)->first();
                if ($existingCollection) {
                    throw new \DomainException("COD has already been recorded for parcel {$parcel->tracking_number}.");
                }

                $expectedCod = Money::normalize($parcel->cod_amount);
                $collectedAmount = $outcome === 'partial_delivered'
                    ? Money::normalize($data['collected_amount'] ?? $expectedCod)
                    : $expectedCod;

                if (Money::compare($collectedAmount, '0.00') < 0 || Money::compare($collectedAmount, $expectedCod) > 0) {
                    throw new \DomainException('Collected COD amount must be between 0.00 and the parcel COD amount.');
                }

                $collectionType = Money::compare($collectedAmount, $expectedCod) === 0
                    ? 'full'
                    : (Money::compare($collectedAmount, '0.00') === 0 ? 'none' : 'partial');

                $createdCollection = DeliveryCollection::create([
                    'company_id' => $parcel->company_id,
                    'branch_id' => $locked->branch_id,
                    'parcel_id' => $parcel->id,
                    'delivery_assignment_id' => $locked->id,
                    'delivery_agent_id' => $locked->delivery_agent_id,
                    'expected_cod_amount' => $expectedCod,
                    'collected_amount' => $collectedAmount,
                    'collection_type' => $collectionType,
                    'status' => 'held_by_agent',
                    'idempotency_key' => $data['idempotency_key'] ?? null,
                    'collected_at' => now(),
                ]);
            }

            $pod = ProofOfDelivery::create([
                'delivery_assignment_id' => $locked->id,
                'parcel_id' => $parcel->id,
                'delivery_agent_id' => $locked->delivery_agent_id,
                'receiver_name' => $data['receiver_name'],
                'receiver_relation' => $data['receiver_relation'] ?? 'Self',
                'otp_verified' => (bool) $locked->otp_hash,
                'signature_data' => $data['signature_data'] ?? null,
                'signature_path' => $data['signature_path'] ?? null,
                'photo_path' => $data['photo_path'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'delivered_at' => now(),
            ]);

            DeliveryAttempt::create([
                'delivery_assignment_id' => $locked->id,
                'parcel_id' => $parcel->id,
                'delivery_agent_id' => $locked->delivery_agent_id,
                'attempt_number' => $attemptNumber,
                'outcome' => $outcome,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'remarks' => $data['remarks'] ?? "Received by {$data['receiver_name']}",
                'attempted_at' => now(),
            ]);

            $locked->update([
                'attempt_count' => $attemptNumber,
                'status' => $outcome,
                'is_active' => false,
                'otp_verified_at' => $locked->otp_hash ? now() : null,
                'completed_at' => now(),
                'delivery_commission' => $commission,
            ]);

            $this->stateMachine->transition($parcel, $targetStatus, $actor, [
                'branch_id' => $locked->branch_id,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'proof_image_path' => $data['photo_path'] ?? null,
                'remarks' => $data['remarks'] ?? "Delivered to {$data['receiver_name']}",
            ]);

            $this->codReconciliationService->recordFromDelivery($parcel->fresh(['charge']), $locked, $createdCollection, $actor);

            return $pod;
        });
    }

    /**
     * Record a failed delivery attempt with a standardized failure reason and optional GPS.
     *
     * @param  array<string, mixed>  $data
     */
    public function markFailed(DeliveryAssignment $assignment, User $actor, array $data): DeliveryAttempt
    {
        if (! in_array($data['failed_reason'] ?? '', DeliveryAttempt::FAILED_REASONS, true)) {
            throw new \DomainException('A valid failed delivery reason is required.');
        }

        return DB::transaction(function () use ($assignment, $actor, $data): DeliveryAttempt {
            /** @var DeliveryAssignment $locked */
            $locked = DeliveryAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            /** @var Parcel $parcel */
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($locked->parcel_id);

            if (! $locked->is_active || $locked->status !== 'out_for_delivery' || $parcel->current_status !== 'Out for Delivery') {
                throw new \DomainException('Parcel must be Out for Delivery before marking delivery failed.');
            }

            $attemptNumber = $locked->attempt_count + 1;

            $attempt = DeliveryAttempt::create([
                'delivery_assignment_id' => $locked->id,
                'parcel_id' => $parcel->id,
                'delivery_agent_id' => $locked->delivery_agent_id,
                'attempt_number' => $attemptNumber,
                'outcome' => 'failed',
                'failed_reason' => $data['failed_reason'],
                'next_reattempt_date' => $data['next_reattempt_date'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'attempted_at' => now(),
            ]);

            $locked->update([
                'attempt_count' => $attemptNumber,
                'status' => 'failed',
            ]);

            $this->stateMachine->transition($parcel, 'Delivery Failed', $actor, [
                'branch_id' => $locked->branch_id,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'remarks' => $data['failed_reason'].(! empty($data['remarks']) ? ': '.$data['remarks'] : ''),
            ]);

            return $attempt;
        });
    }

    public function scheduleReattempt(DeliveryAssignment $assignment, User $actor, string $nextDate, ?string $notes = null): DeliveryAssignment
    {
        return DB::transaction(function () use ($assignment, $actor, $nextDate, $notes): DeliveryAssignment {
            /** @var DeliveryAssignment $locked */
            $locked = DeliveryAssignment::query()->with('parcel')->lockForUpdate()->findOrFail($assignment->id);

            if (! $locked->is_active || $locked->status !== 'failed') {
                throw new \DomainException('Only failed active assignments can be scheduled for reattempt.');
            }

            $locked->update([
                'status' => 'reattempt_scheduled',
                'scheduled_date' => $nextDate,
                'notes' => $notes ?? $locked->notes,
            ]);

            $this->stateMachine->transition($locked->parcel, 'Reattempt Scheduled', $actor, [
                'branch_id' => $locked->branch_id,
                'remarks' => "Reattempt scheduled for {$nextDate}".($notes ? " ({$notes})" : ''),
            ]);

            return $locked->fresh();
        });
    }

    public function agentLoadSummary(?int $companyId = null, ?array $branchIds = null): Collection
    {
        $agents = User::query()
            ->role('Delivery Man')
            ->where('status', 'active')
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('primary_branch_id', $branchIds === [] ? [-1] : $branchIds))
            ->with('primaryBranch:id,name,code')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'primary_branch_id']);

        $activeCounts = DeliveryAssignment::query()
            ->where('is_active', true)
            ->whereIn('status', ['assigned', 'out_for_delivery', 'reattempt_scheduled'])
            ->selectRaw('delivery_agent_id, COUNT(*) as total')
            ->groupBy('delivery_agent_id')
            ->pluck('total', 'delivery_agent_id');

        $cashHeld = DeliveryCollection::query()
            ->where('status', 'held_by_agent')
            ->selectRaw('delivery_agent_id, SUM(collected_amount) as total_cash')
            ->groupBy('delivery_agent_id')
            ->pluck('total_cash', 'delivery_agent_id');

        return $agents->map(function (User $agent) use ($activeCounts, $cashHeld) {
            $agent->active_load = (int) ($activeCounts[$agent->id] ?? 0);
            $agent->cash_in_hand = number_format((float) ($cashHeld[$agent->id] ?? 0), 2, '.', '');

            return $agent;
        });
    }
}
