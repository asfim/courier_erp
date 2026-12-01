<?php

namespace App\Modules\Pickup\Services;

use App\Models\User;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\ParcelStateMachine;
use App\Modules\Pickup\Models\PickupAssignment;
use App\Modules\Pickup\Models\PickupHistory;
use App\Modules\Pickup\Models\PickupRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PickupService
{
    public function __construct(
        private readonly ParcelStateMachine $stateMachine,
    ) {}

    /**
     * Create a new merchant pickup request and optionally link pre-booked parcels.
     *
     * @param  array<string, mixed>  $data
     */
    public function createRequest(array $data, Merchant $merchant, User $actor): PickupRequest
    {
        return DB::transaction(function () use ($data, $merchant, $actor): PickupRequest {
            $prefix = 'PKP-'.now()->format('Ymd');
            $seq = (int) PickupRequest::withTrashed()->where('request_number', 'like', $prefix.'-%')->count() + 1;
            $reqNo = sprintf('%s-%06d', $prefix, $seq);
            while (PickupRequest::withTrashed()->where('request_number', $reqNo)->exists()) {
                $seq++;
                $reqNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $pickup = PickupRequest::create([
                'company_id' => $merchant->company_id,
                'branch_id' => (int) ($data['branch_id'] ?? $merchant->assigned_branch_id),
                'merchant_id' => $merchant->id,
                'merchant_address_id' => $data['merchant_address_id'] ?? null,
                'requested_by' => $actor->id,
                'request_number' => $reqNo,
                'pickup_address' => $data['pickup_address'],
                'pickup_area' => $data['pickup_area'] ?? null,
                'pickup_route' => $data['pickup_route'] ?? null,
                'contact_name' => $data['contact_name'],
                'contact_phone' => $data['contact_phone'],
                'scheduled_date' => $data['scheduled_date'],
                'scheduled_time_slot' => $data['scheduled_time_slot'] ?? null,
                'estimated_parcel_count' => (int) ($data['estimated_parcel_count'] ?? 1),
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
            ]);

            if (! empty($data['parcel_ids']) && is_array($data['parcel_ids'])) {
                $parcels = Parcel::query()
                    ->where('merchant_id', $merchant->id)
                    ->whereIn('id', $data['parcel_ids'])
                    ->whereIn('current_status', ['Booking Created', 'Pickup Requested'])
                    ->get();

                foreach ($parcels as $parcel) {
                    $pickup->parcels()->syncWithoutDetaching([$parcel->id => ['scanned_at' => now()]]);
                    if ($parcel->current_status === 'Booking Created') {
                        $this->stateMachine->transition($parcel, 'Pickup Requested', $actor, [
                            'branch_id' => $pickup->branch_id,
                            'remarks' => "Linked to pickup request {$pickup->request_number}",
                        ]);
                    }
                }
            }

            PickupHistory::create([
                'pickup_request_id' => $pickup->id,
                'previous_status' => null,
                'new_status' => 'pending',
                'actor_id' => $actor->id,
                'remarks' => 'Merchant submitted pickup request',
                'created_at' => now(),
            ]);

            return $pickup;
        });
    }

    public function approve(PickupRequest $pickup, User $actor): PickupRequest
    {
        return DB::transaction(function () use ($pickup, $actor): PickupRequest {
            /** @var PickupRequest $locked */
            $locked = PickupRequest::query()->lockForUpdate()->findOrFail($pickup->id);
            if ($locked->status !== 'pending') {
                throw new \DomainException('Only pending pickup requests can be approved.');
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            $this->logHistory($locked, 'pending', 'approved', $actor, 'Approved for agent assignment');

            return $locked->fresh();
        });
    }

    public function reject(PickupRequest $pickup, User $actor, string $reason): PickupRequest
    {
        return DB::transaction(function () use ($pickup, $actor, $reason): PickupRequest {
            /** @var PickupRequest $locked */
            $locked = PickupRequest::query()->lockForUpdate()->findOrFail($pickup->id);
            if (! in_array($locked->status, ['pending', 'approved'], true)) {
                throw new \DomainException('Pickup request cannot be rejected in its current status.');
            }

            $prev = $locked->status;
            $locked->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
            ]);

            $this->logHistory($locked, $prev, 'rejected', $actor, $reason);

            return $locked->fresh();
        });
    }

    /**
     * Assign a pickup agent and generate a hashed 6-digit pickup OTP (plaintext returned once).
     */
    public function assignAgent(PickupRequest $pickup, User $agent, User $actor, ?string $routeName = null): string
    {
        if (! $agent->hasRole('Pickup Agent')) {
            throw new \DomainException('Selected user does not hold the Pickup Agent role.');
        }

        return DB::transaction(function () use ($pickup, $agent, $actor, $routeName): string {
            /** @var PickupRequest $locked */
            $locked = PickupRequest::query()->lockForUpdate()->findOrFail($pickup->id);
            if (! in_array($locked->status, ['approved', 'assigned', 'failed'], true)) {
                throw new \DomainException('Pickup request must be approved before assigning an agent.');
            }

            $locked->assignments()->whereIn('status', ['assigned', 'accepted'])->update(['status' => 'reassigned']);

            PickupAssignment::create([
                'pickup_request_id' => $locked->id,
                'pickup_agent_id' => $agent->id,
                'assigned_by' => $actor->id,
                'route_name' => $routeName ?? $locked->pickup_route,
                'status' => 'assigned',
                'assigned_at' => now(),
            ]);

            $plainOtp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $prev = $locked->status;

            $locked->update([
                'status' => 'assigned',
                'pickup_route' => $routeName ?? $locked->pickup_route,
                'otp_hash' => Hash::make($plainOtp),
                'otp_verified_at' => null,
            ]);

            foreach ($locked->parcels as $parcel) {
                if (in_array($parcel->current_status, ['Booking Created', 'Pickup Requested'], true)) {
                    $this->stateMachine->transition($parcel, 'Pickup Assigned', $actor, [
                        'branch_id' => $locked->branch_id,
                        'remarks' => "Assigned to Pickup Agent {$agent->name}",
                    ]);
                }
            }

            $this->logHistory($locked, $prev, 'assigned', $actor, "Assigned to {$agent->name}");
            AuditLogger::log('pickup_assigned', 'pickups', $locked, null, ['agent_id' => $agent->id], "Assigned {$locked->request_number} to {$agent->name}", $actor->id);

            return $plainOtp;
        });
    }

    /**
     * Complete parcel pickup collection with OTP check, count/weight verification, photo, and commission.
     *
     * @param  array<string, mixed>  $data
     */
    public function completePickup(PickupRequest $pickup, User $actor, array $data): PickupRequest
    {
        return DB::transaction(function () use ($pickup, $actor, $data): PickupRequest {
            /** @var PickupRequest $locked */
            $locked = PickupRequest::query()->lockForUpdate()->findOrFail($pickup->id);

            if (! in_array($locked->status, ['assigned', 'in_progress'], true)) {
                throw new \DomainException('Pickup request is not in an assignable/collectible state.');
            }

            if ($locked->otp_hash) {
                $inputOtp = trim((string) ($data['otp'] ?? ''));
                if ($inputOtp === '' || ! Hash::check($inputOtp, $locked->otp_hash)) {
                    throw new \DomainException('Invalid merchant pickup OTP.');
                }
            }

            $prev = $locked->status;
            $locked->update([
                'status' => 'picked_up',
                'actual_parcel_count' => (int) $data['actual_parcel_count'],
                'verified_weight_kg' => $data['verified_weight_kg'],
                'pickup_photo_path' => $data['pickup_photo_path'] ?? $locked->pickup_photo_path,
                'merchant_signature_path' => $data['merchant_signature_path'] ?? $locked->merchant_signature_path,
                'pickup_commission' => $data['pickup_commission'] ?? '0.00',
                'otp_verified_at' => now(),
                'notes' => $data['notes'] ?? $locked->notes,
            ]);

            $locked->assignments()->whereIn('status', ['assigned', 'accepted'])->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            if (! empty($data['parcel_ids']) && is_array($data['parcel_ids'])) {
                foreach ($data['parcel_ids'] as $parcelId) {
                    $locked->parcels()->syncWithoutDetaching([(int) $parcelId => ['scanned_at' => now()]]);
                }
                $locked->load('parcels');
            }

            foreach ($locked->parcels as $parcel) {
                if (in_array($parcel->current_status, ['Booking Created', 'Pickup Requested', 'Pickup Assigned'], true)) {
                    if ($parcel->current_status === 'Booking Created') {
                        $this->stateMachine->transition($parcel, 'Pickup Assigned', $actor, ['branch_id' => $locked->branch_id]);
                    } elseif ($parcel->current_status === 'Pickup Requested') {
                        $this->stateMachine->transition($parcel, 'Pickup Assigned', $actor, ['branch_id' => $locked->branch_id]);
                    }
                    $this->stateMachine->transition($parcel->fresh(), 'Picked Up', $actor, [
                        'branch_id' => $locked->branch_id,
                        'remarks' => "Collected via pickup {$locked->request_number}",
                    ]);
                }
            }

            $this->logHistory($locked, $prev, 'picked_up', $actor, "Collected {$locked->actual_parcel_count} parcels ({$locked->verified_weight_kg} KG)");

            return $locked->fresh();
        });
    }

    public function markFailed(PickupRequest $pickup, User $actor, string $reason): PickupRequest
    {
        return DB::transaction(function () use ($pickup, $actor, $reason): PickupRequest {
            /** @var PickupRequest $locked */
            $locked = PickupRequest::query()->lockForUpdate()->findOrFail($pickup->id);
            $prev = $locked->status;

            $locked->update([
                'status' => 'failed',
                'failure_reason' => $reason,
            ]);

            $locked->assignments()->whereIn('status', ['assigned', 'accepted'])->update(['status' => 'failed']);
            $this->logHistory($locked, $prev, 'failed', $actor, $reason);

            return $locked->fresh();
        });
    }

    public function receiveAtOriginBranch(PickupRequest $pickup, User $actor): PickupRequest
    {
        return DB::transaction(function () use ($pickup, $actor): PickupRequest {
            /** @var PickupRequest $locked */
            $locked = PickupRequest::query()->lockForUpdate()->findOrFail($pickup->id);
            if ($locked->status !== 'picked_up') {
                throw new \DomainException('Pickup must be in Picked Up status before origin branch receiving.');
            }

            $locked->update(['status' => 'received_at_branch']);

            foreach ($locked->parcels as $parcel) {
                if ($parcel->current_status === 'Picked Up') {
                    $this->stateMachine->transition($parcel, 'Received at Origin Branch', $actor, [
                        'branch_id' => $locked->branch_id,
                        'remarks' => "Origin branch received from pickup {$locked->request_number}",
                    ]);
                }
            }

            $this->logHistory($locked, 'picked_up', 'received_at_branch', $actor, 'Verified and received at origin branch');

            return $locked->fresh();
        });
    }

    private function logHistory(PickupRequest $pickup, ?string $prev, string $new, User $actor, string $remarks): void
    {
        PickupHistory::create([
            'pickup_request_id' => $pickup->id,
            'previous_status' => $prev,
            'new_status' => $new,
            'actor_id' => $actor->id,
            'remarks' => $remarks,
            'created_at' => now(),
        ]);
    }
}
