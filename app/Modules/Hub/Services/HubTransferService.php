<?php

namespace App\Modules\Hub\Services;

use App\Models\User;
use App\Modules\Hub\Models\Bag;
use App\Modules\Hub\Models\HubDispatch;
use App\Modules\Hub\Models\HubReceipt;
use App\Modules\Hub\Models\Manifest;
use App\Modules\Hub\Models\ManifestItem;
use App\Modules\Hub\Models\ParcelTransfer;
use App\Modules\Hub\Models\TransferItem;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Models\ParcelScan;
use App\Modules\Parcel\Services\ParcelStateMachine;
use Illuminate\Support\Facades\DB;

class HubTransferService
{
    public function __construct(
        private readonly ParcelStateMachine $stateMachine,
    ) {}

    public function createBag(array $data, User $actor): Bag
    {
        return DB::transaction(function () use ($data, $actor): Bag {
            $prefix = 'BAG-'.now()->format('Ymd');
            $seq = (int) Bag::query()->where('bag_number', 'like', $prefix.'-%')->count() + 1;
            $bagNo = sprintf('%s-%04d', $prefix, $seq);
            while (Bag::query()->where('bag_number', $bagNo)->exists()) {
                $seq++;
                $bagNo = sprintf('%s-%04d', $prefix, $seq);
            }

            return Bag::create([
                'company_id' => (int) $data['company_id'],
                'origin_hub_id' => $data['origin_hub_id'] ?? null,
                'origin_branch_id' => $data['origin_branch_id'] ?? null,
                'destination_hub_id' => $data['destination_hub_id'] ?? null,
                'destination_branch_id' => $data['destination_branch_id'] ?? null,
                'bag_number' => $bagNo,
                'seal_number' => $data['seal_number'] ?? null,
                'status' => 'open',
                'created_by' => $actor->id,
            ]);
        });
    }

    public function addParcelToBag(Bag $bag, Parcel $parcel, User $actor): Bag
    {
        return DB::transaction(function () use ($bag, $parcel, $actor): Bag {
            /** @var Bag $lockedBag */
            $lockedBag = Bag::query()->lockForUpdate()->findOrFail($bag->id);
            if ($lockedBag->status !== 'open') {
                throw new \DomainException("Bag {$lockedBag->bag_number} is sealed and cannot accept additional parcels.");
            }

            if ($lockedBag->parcels()->where('parcel_id', $parcel->id)->exists()) {
                throw new \DomainException("Parcel {$parcel->tracking_number} is already packed in bag {$lockedBag->bag_number}.");
            }

            $lockedBag->parcels()->attach($parcel->id, [
                'added_by' => $actor->id,
                'added_at' => now(),
            ]);

            $lockedBag->update([
                'parcel_count' => $lockedBag->parcels()->count(),
                'total_weight_kg' => (string) $lockedBag->parcels()->sum('weight_kg'),
            ]);

            ParcelScan::create([
                'company_id' => $lockedBag->company_id,
                'parcel_id' => $parcel->id,
                'bag_id' => $lockedBag->id,
                'branch_id' => $lockedBag->origin_branch_id,
                'hub_id' => $lockedBag->origin_hub_id,
                'scanned_by' => $actor->id,
                'scan_type' => 'bag_load',
                'barcode_value' => $parcel->tracking_number,
                'scan_method' => 'manual',
                'remarks' => "Packed into bag {$lockedBag->bag_number}",
                'scanned_at' => now(),
            ]);

            return $lockedBag->fresh('parcels');
        });
    }

    public function sealBag(Bag $bag): Bag
    {
        if ($bag->parcel_count < 1) {
            throw new \DomainException('Cannot seal an empty bag.');
        }
        $bag->update(['status' => 'sealed', 'sealed_at' => now()]);

        return $bag->fresh();
    }

    /**
     * Step 1–3: Create inter-branch / hub transfer with selected parcels.
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $parcelIds
     */
    public function createTransfer(array $data, array $parcelIds, User $actor): ParcelTransfer
    {
        if ($parcelIds === []) {
            throw new \DomainException('At least one parcel must be selected for transfer.');
        }

        return DB::transaction(function () use ($data, $parcelIds, $actor): ParcelTransfer {
            $prefix = 'TRF-'.now()->format('Ymd');
            $seq = (int) ParcelTransfer::withTrashed()->where('transfer_number', 'like', $prefix.'-%')->count() + 1;
            $trfNo = sprintf('%s-%04d', $prefix, $seq);
            while (ParcelTransfer::withTrashed()->where('transfer_number', $trfNo)->exists()) {
                $seq++;
                $trfNo = sprintf('%s-%04d', $prefix, $seq);
            }

            $transfer = ParcelTransfer::create([
                'company_id' => (int) $data['company_id'],
                'transfer_number' => $trfNo,
                'transfer_type' => $data['transfer_type'],
                'from_branch_id' => $data['from_branch_id'] ?? null,
                'from_hub_id' => $data['from_hub_id'] ?? null,
                'to_branch_id' => $data['to_branch_id'] ?? null,
                'to_hub_id' => $data['to_hub_id'] ?? null,
                'vehicle_number' => $data['vehicle_number'] ?? null,
                'driver_name' => $data['driver_name'] ?? null,
                'driver_phone' => $data['driver_phone'] ?? null,
                'requested_by' => $actor->id,
                'status' => 'pending_approval',
                'expected_count' => count($parcelIds),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach (array_unique($parcelIds) as $parcelId) {
                TransferItem::create([
                    'parcel_transfer_id' => $transfer->id,
                    'parcel_id' => (int) $parcelId,
                    'receive_status' => 'pending',
                ]);
            }

            return $transfer->load('items.parcel');
        });
    }

    /**
     * Step 4–5: Approve transfer and generate its official Manifest.
     */
    public function approveAndGenerateManifest(ParcelTransfer $transfer, User $actor, array $vehicleData = []): Manifest
    {
        return DB::transaction(function () use ($transfer, $actor, $vehicleData): Manifest {
            /** @var ParcelTransfer $locked */
            $locked = ParcelTransfer::query()->with('items.parcel.destinationBranch')->lockForUpdate()->findOrFail($transfer->id);
            if (! in_array($locked->status, ['draft', 'pending_approval'], true)) {
                throw new \DomainException('Transfer is already approved or dispatched.');
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'vehicle_number' => $vehicleData['vehicle_number'] ?? $locked->vehicle_number,
                'driver_name' => $vehicleData['driver_name'] ?? $locked->driver_name,
                'driver_phone' => $vehicleData['driver_phone'] ?? $locked->driver_phone,
            ]);

            if ($locked->manifest) {
                return $locked->manifest;
            }

            $prefix = 'MAN-'.now()->format('Ymd');
            $seq = (int) Manifest::query()->where('manifest_number', 'like', $prefix.'-%')->count() + 1;
            $manNo = sprintf('%s-%04d', $prefix, $seq);
            while (Manifest::query()->where('manifest_number', $manNo)->exists()) {
                $seq++;
                $manNo = sprintf('%s-%04d', $prefix, $seq);
            }

            $totalWeight = '0.000';
            foreach ($locked->items as $item) {
                $totalWeight = bcadd($totalWeight, (string) $item->parcel->weight_kg, 3);
            }

            $manifest = Manifest::create([
                'company_id' => $locked->company_id,
                'parcel_transfer_id' => $locked->id,
                'manifest_number' => $manNo,
                'vehicle_number' => $locked->vehicle_number,
                'driver_name' => $locked->driver_name,
                'driver_phone' => $locked->driver_phone,
                'total_parcels' => $locked->items->count(),
                'total_weight_kg' => $totalWeight,
                'generated_by' => $actor->id,
                'generated_at' => now(),
            ]);

            foreach ($locked->items as $item) {
                ManifestItem::create([
                    'manifest_id' => $manifest->id,
                    'parcel_id' => $item->parcel_id,
                    'tracking_number' => $item->parcel->tracking_number,
                    'destination_branch_name' => $item->parcel->destinationBranch?->name ?? 'Branch',
                    'weight_kg' => $item->parcel->weight_kg,
                    'cod_amount' => $item->parcel->cod_amount,
                ]);
            }

            AuditLogger::log('manifest_generated', 'hubs', $manifest, null, ['manifest_number' => $manNo], "Generated manifest {$manNo} for transfer {$locked->transfer_number}", $actor->id);

            return $manifest->load('items');
        });
    }

    /**
     * Step 6: Dispatch approved transfer and transition parcels into transit.
     */
    public function dispatchTransfer(ParcelTransfer $transfer, User $actor): ParcelTransfer
    {
        return DB::transaction(function () use ($transfer, $actor): ParcelTransfer {
            /** @var ParcelTransfer $locked */
            $locked = ParcelTransfer::query()->with('items.parcel')->lockForUpdate()->findOrFail($transfer->id);
            if ($locked->status !== 'approved' || ! $locked->manifest) {
                throw new \DomainException('Transfer must be approved and have a generated manifest before dispatch.');
            }

            $targetTransitStatus = in_array($locked->transfer_type, ['hub_to_hub', 'hub_to_branch'], true)
                ? 'Dispatched to Destination Hub'
                : 'Dispatched to Hub';

            foreach ($locked->items as $item) {
                $parcel = $item->parcel;
                $item->update([
                    'dispatch_scanned_at' => now(),
                    'dispatch_scanned_by' => $actor->id,
                ]);

                if ($this->stateMachine->canTransition($parcel->current_status, $targetTransitStatus)) {
                    $this->stateMachine->transition($parcel, $targetTransitStatus, $actor, [
                        'branch_id' => $locked->from_branch_id,
                        'hub_id' => $locked->from_hub_id,
                        'remarks' => "Dispatched on transfer {$locked->transfer_number} / Manifest {$locked->manifest->manifest_number}",
                    ]);
                }

                if ($locked->from_hub_id) {
                    HubDispatch::create([
                        'hub_id' => $locked->from_hub_id,
                        'parcel_id' => $parcel->id,
                        'parcel_transfer_id' => $locked->id,
                        'dispatched_by' => $actor->id,
                        'dispatched_at' => now(),
                    ]);
                }

                ParcelScan::create([
                    'company_id' => $locked->company_id,
                    'parcel_id' => $parcel->id,
                    'parcel_transfer_id' => $locked->id,
                    'branch_id' => $locked->from_branch_id,
                    'hub_id' => $locked->from_hub_id,
                    'scanned_by' => $actor->id,
                    'scan_type' => 'transfer_dispatch',
                    'barcode_value' => $parcel->tracking_number,
                    'scan_method' => 'manual',
                    'remarks' => "Transfer dispatch {$locked->transfer_number}",
                    'scanned_at' => now(),
                ]);
            }

            $locked->update([
                'status' => 'dispatched',
                'dispatched_by' => $actor->id,
                'dispatched_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Step 7–9: Destination receiving verification (per-parcel verification: received | missing | damaged).
     *
     * @param  array<int, array{status: string, notes?: ?string}>  $verifications  keyed by transfer_item_id
     */
    public function verifyAndCompleteReceiving(ParcelTransfer $transfer, array $verifications, User $actor): ParcelTransfer
    {
        return DB::transaction(function () use ($transfer, $verifications, $actor): ParcelTransfer {
            /** @var ParcelTransfer $locked */
            $locked = ParcelTransfer::query()->with('items.parcel')->lockForUpdate()->findOrFail($transfer->id);

            if (! in_array($locked->status, ['dispatched', 'partially_received'], true)) {
                throw new \DomainException('A transfer cannot be received before it has been dispatched.');
            }

            $receivedCount = 0;
            $missingCount = 0;
            $damagedCount = 0;

            foreach ($locked->items as $item) {
                $decision = $verifications[$item->id]['status'] ?? null;
                if (! in_array($decision, ['received', 'missing', 'damaged'], true)) {
                    throw new \DomainException("Parcel {$item->parcel->tracking_number} requires explicit receiving verification (received, missing, or damaged).");
                }

                $notes = $verifications[$item->id]['notes'] ?? null;

                $item->update([
                    'receive_status' => $decision,
                    'received_at' => now(),
                    'received_by' => $actor->id,
                    'damage_notes' => $notes,
                ]);

                if ($decision === 'received') {
                    $receivedCount++;
                    $this->applyDestinationReceive($locked, $item->parcel, $actor, 'good', $notes);
                } elseif ($decision === 'damaged') {
                    $damagedCount++;
                    $this->applyDestinationReceive($locked, $item->parcel, $actor, 'damaged', $notes);
                } else {
                    $missingCount++;
                    $this->stateMachine->transition($item->parcel, 'On Hold', $actor, [
                        'branch_id' => $locked->to_branch_id,
                        'hub_id' => $locked->to_hub_id,
                        'remarks' => "Marked MISSING on transfer {$locked->transfer_number}: ".($notes ?? 'Pending investigation'),
                    ]);
                }
            }

            $finalStatus = ($missingCount > 0 || $damagedCount > 0) ? 'partially_received' : 'completed';

            $locked->update([
                'status' => $finalStatus,
                'received_by' => $actor->id,
                'received_at' => now(),
                'completed_at' => $finalStatus === 'completed' ? now() : null,
                'received_count' => $receivedCount,
                'missing_count' => $missingCount,
                'damaged_count' => $damagedCount,
            ]);

            AuditLogger::log(
                'transfer_receiving_verified',
                'hubs',
                $locked,
                null,
                compact('receivedCount', 'missingCount', 'damagedCount', 'finalStatus'),
                "Verified transfer {$locked->transfer_number}: {$receivedCount} received, {$missingCount} missing, {$damagedCount} damaged",
                $actor->id,
            );

            return $locked->fresh('items');
        });
    }

    private function applyDestinationReceive(ParcelTransfer $transfer, Parcel $parcel, User $actor, string $condition, ?string $notes): void
    {
        $targetStatus = match ($transfer->transfer_type) {
            'branch_to_hub' => 'Received at Hub',
            'hub_to_hub' => 'Received at Destination Hub',
            default => 'Received at Destination Branch',
        };

        if ($this->stateMachine->canTransition($parcel->current_status, $targetStatus)) {
            $this->stateMachine->transition($parcel, $targetStatus, $actor, [
                'branch_id' => $transfer->to_branch_id ?? $parcel->current_branch_id,
                'hub_id' => $transfer->to_hub_id,
                'remarks' => "Verified {$condition} via transfer {$transfer->transfer_number}".($notes ? " ({$notes})" : ''),
            ]);
        }

        if ($transfer->to_hub_id) {
            HubReceipt::create([
                'hub_id' => $transfer->to_hub_id,
                'parcel_id' => $parcel->id,
                'parcel_transfer_id' => $transfer->id,
                'received_by' => $actor->id,
                'condition' => $condition,
                'notes' => $notes,
                'received_at' => now(),
            ]);
        } else {
            $parcel->update(['current_hub_id' => null]);
        }

        ParcelScan::create([
            'company_id' => $transfer->company_id,
            'parcel_id' => $parcel->id,
            'parcel_transfer_id' => $transfer->id,
            'branch_id' => $transfer->to_branch_id,
            'hub_id' => $transfer->to_hub_id,
            'scanned_by' => $actor->id,
            'scan_type' => 'transfer_receive',
            'barcode_value' => $parcel->tracking_number,
            'scan_method' => 'manual',
            'remarks' => "Transfer receiving ({$condition})",
            'scanned_at' => now(),
        ]);
    }
}
