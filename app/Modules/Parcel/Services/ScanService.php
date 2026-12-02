<?php

namespace App\Modules\Parcel\Services;

use App\Models\User;
use App\Modules\Hub\Models\Hub;
use App\Modules\Hub\Models\HubDispatch;
use App\Modules\Hub\Models\HubReceipt;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Models\ParcelScan;
use Illuminate\Support\Facades\DB;

class ScanService
{
    public const SCAN_TARGET_STATUS = [
        'origin_receive' => 'Received at Origin Branch',
        'hub_receive' => 'Received at Hub',
        'sorting_start' => 'Sorting in Progress',
        'sorting_complete' => 'Sorting Completed',
        'dest_hub_receive' => 'Received at Destination Hub',
        'dest_branch_receive' => 'Received at Destination Branch',
    ];

    public function __construct(
        private readonly ParcelStateMachine $stateMachine,
    ) {}

    /**
     * Scan a parcel barcode/QR and execute an idempotent, state-validated operational action.
     *
     * @param  array<string, mixed>  $meta
     */
    public function scanParcel(
        string $barcodeValue,
        string $scanType,
        User $actor,
        array $meta = [],
    ): ParcelScan {
        $code = strtoupper(trim($barcodeValue));
        $parcel = Parcel::query()->where('tracking_number', $code)->first();

        if (! $parcel) {
            throw new \DomainException("No parcel found matching barcode [{$code}].");
        }

        if (! $actor->isSuperAdmin() && ! $actor->canAccessCompany($parcel->company_id)) {
            throw new \DomainException('You are not authorized to scan parcels from another company.');
        }

        if (! empty($meta['idempotency_key'])) {
            $existing = ParcelScan::query()->where('idempotency_key', $meta['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
        }

        $targetStatus = self::SCAN_TARGET_STATUS[$scanType] ?? null;
        if (! $targetStatus) {
            throw new \DomainException("Unsupported scan action [{$scanType}].");
        }

        $branchId = ! empty($meta['branch_id']) ? (int) $meta['branch_id'] : null;
        $hubId = ! empty($meta['hub_id']) ? (int) $meta['hub_id'] : null;

        if ($branchId && ! $actor->canAccessBranch($branchId)) {
            throw new \DomainException('You are not authorized to scan parcels for the selected branch.');
        }

        if ($hubId) {
            $hub = Hub::query()->accessibleBy($actor)->find($hubId);
            if (! $hub) {
                throw new \DomainException('You are not authorized to scan parcels for the selected hub.');
            }
            $branchId = $branchId ?? $hub->branch_id;
        }

        return DB::transaction(function () use ($parcel, $scanType, $targetStatus, $actor, $meta, $code, $branchId, $hubId): ParcelScan {
            /** @var Parcel $locked */
            $locked = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);

            // Prevent duplicate operational scans into the exact same state/facility
            if ($locked->current_status === $targetStatus) {
                throw new \DomainException("Duplicate scan blocked: Parcel {$locked->tracking_number} is already in status [{$targetStatus}].");
            }

            if (in_array($scanType, ['hub_receive', 'dest_hub_receive'], true) && ! $hubId) {
                throw new \DomainException('Hub selection is required when performing a hub receiving scan.');
            }

            $this->stateMachine->transition($locked, $targetStatus, $actor, [
                'branch_id' => $branchId,
                'hub_id' => $hubId,
                'remarks' => $meta['remarks'] ?? "Barcode scan ({$scanType})",
            ]);

            if (in_array($scanType, ['hub_receive', 'dest_hub_receive'], true) && $hubId) {
                HubReceipt::create([
                    'hub_id' => $hubId,
                    'parcel_id' => $locked->id,
                    'received_by' => $actor->id,
                    'condition' => 'good',
                    'notes' => $meta['remarks'] ?? 'Direct hub barcode scan',
                    'received_at' => now(),
                ]);
            }

            if ($scanType === 'dest_branch_receive') {
                $locked->update(['current_hub_id' => null]);
            }

            return ParcelScan::create([
                'company_id' => $locked->company_id,
                'parcel_id' => $locked->id,
                'branch_id' => $branchId,
                'hub_id' => $hubId,
                'scanned_by' => $actor->id,
                'scan_type' => $scanType,
                'barcode_value' => $code,
                'scan_method' => $meta['scan_method'] ?? 'manual',
                'idempotency_key' => $meta['idempotency_key'] ?? null,
                'remarks' => $meta['remarks'] ?? null,
                'scanned_at' => now(),
            ]);
        });
    }
}
