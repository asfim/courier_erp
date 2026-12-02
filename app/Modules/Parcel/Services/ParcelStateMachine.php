<?php

namespace App\Modules\Parcel\Services;

use App\Models\User;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Integration\Services\NotificationDispatcher;
use App\Modules\Integration\Services\WebhookService;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Models\ParcelStatusHistory;
use Illuminate\Support\Facades\DB;

class ParcelStateMachine
{
    /**
     * All 23 official parcel lifecycle statuses.
     *
     * @var list<string>
     */
    public const STATUSES = [
        'Booking Created',
        'Pickup Requested',
        'Pickup Assigned',
        'Picked Up',
        'Received at Origin Branch',
        'Dispatched to Hub',
        'Received at Hub',
        'Sorting in Progress',
        'Sorting Completed',
        'Dispatched to Destination Hub',
        'Received at Destination Hub',
        'Received at Destination Branch',
        'Delivery Assigned',
        'Out for Delivery',
        'Delivered',
        'Partial Delivered',
        'Delivery Failed',
        'Reattempt Scheduled',
        'Return Requested',
        'Return in Transit',
        'Returned to Merchant',
        'Cancelled',
        'On Hold',
    ];

    /**
     * Strictly enforced allowed status transitions.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        'Booking Created' => ['Pickup Requested', 'Pickup Assigned', 'Received at Origin Branch', 'Cancelled', 'On Hold'],
        'Pickup Requested' => ['Pickup Assigned', 'Received at Origin Branch', 'Cancelled', 'On Hold'],
        'Pickup Assigned' => ['Picked Up', 'Pickup Requested', 'Cancelled', 'On Hold'],
        'Picked Up' => ['Received at Origin Branch', 'On Hold'],
        'Received at Origin Branch' => ['Dispatched to Hub', 'Received at Destination Branch', 'Delivery Assigned', 'Return Requested', 'Cancelled', 'On Hold'],
        'Dispatched to Hub' => ['Received at Hub', 'Received at Destination Branch', 'On Hold'],
        'Received at Hub' => ['Sorting in Progress', 'Sorting Completed', 'On Hold'],
        'Sorting in Progress' => ['Sorting Completed', 'On Hold'],
        'Sorting Completed' => ['Dispatched to Destination Hub', 'Received at Destination Branch', 'Return in Transit', 'On Hold'],
        'Dispatched to Destination Hub' => ['Received at Destination Hub', 'Received at Destination Branch', 'On Hold'],
        'Received at Destination Hub' => ['Received at Destination Branch', 'Delivery Assigned', 'Return in Transit', 'On Hold'],
        'Received at Destination Branch' => ['Delivery Assigned', 'Return Requested', 'On Hold'],
        'Delivery Assigned' => ['Out for Delivery', 'Received at Destination Branch', 'On Hold'],
        'Out for Delivery' => ['Delivered', 'Partial Delivered', 'Delivery Failed', 'On Hold'],
        'Delivered' => ['Return Requested'],
        'Partial Delivered' => ['Return Requested', 'Return in Transit'],
        'Delivery Failed' => ['Reattempt Scheduled', 'Return Requested', 'Return in Transit', 'On Hold'],
        'Reattempt Scheduled' => ['Delivery Assigned', 'Out for Delivery', 'Return Requested', 'On Hold'],
        'Return Requested' => ['Return in Transit', 'Returned to Merchant', 'On Hold'],
        'Return in Transit' => ['Returned to Merchant', 'On Hold'],
        'Returned to Merchant' => [],
        'Cancelled' => [],
        'On Hold' => [
            'Booking Created',
            'Pickup Requested',
            'Pickup Assigned',
            'Received at Origin Branch',
            'Received at Hub',
            'Received at Destination Branch',
            'Delivery Assigned',
            'Reattempt Scheduled',
            'Return Requested',
            'Cancelled',
        ],
    ];

    public function canTransition(string $from, string $to): bool
    {
        if (! in_array($to, self::STATUSES, true)) {
            return false;
        }

        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * @return list<string>
     */
    public function allowedNextStatuses(string $currentStatus): array
    {
        return self::TRANSITIONS[$currentStatus] ?? [];
    }

    /**
     * Perform an atomic, audited, state-validated parcel transition.
     *
     * @param  array<string, mixed>  $meta
     */
    public function transition(Parcel $parcel, string $newStatus, ?User $actor = null, array $meta = []): ParcelStatusHistory
    {
        $result = DB::transaction(function () use ($parcel, $newStatus, $actor, $meta): ParcelStatusHistory {
            /** @var Parcel $locked */
            $locked = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
            $previous = $locked->current_status;

            if (! $this->canTransition($previous, $newStatus)) {
                throw new \DomainException("Invalid parcel status transition from [{$previous}] to [{$newStatus}].");
            }

            if ($newStatus === 'Cancelled' && ! $locked->isCancellable()) {
                throw new \DomainException("Parcel {$locked->tracking_number} cannot be cancelled in status [{$previous}].");
            }

            $updates = [
                'current_status' => $newStatus,
            ];

            if (array_key_exists('branch_id', $meta) && $meta['branch_id'] !== null) {
                $updates['current_branch_id'] = (int) $meta['branch_id'];
            }
            if (array_key_exists('hub_id', $meta) && $meta['hub_id'] !== null) {
                $updates['current_hub_id'] = (int) $meta['hub_id'];
            }
            if (in_array($newStatus, ['Delivered', 'Partial Delivered'], true)) {
                $updates['delivered_at'] = now();
            }
            if ($newStatus === 'Cancelled') {
                $updates['cancelled_at'] = now();
                $updates['cancellation_reason'] = $meta['remarks'] ?? $locked->cancellation_reason;
            }

            $locked->update($updates);

            $history = ParcelStatusHistory::create([
                'parcel_id' => $locked->id,
                'previous_status' => $previous,
                'new_status' => $newStatus,
                'updated_by' => $actor?->id,
                'branch_id' => $meta['branch_id'] ?? $locked->current_branch_id,
                'hub_id' => $meta['hub_id'] ?? $locked->current_hub_id,
                'latitude' => $meta['latitude'] ?? null,
                'longitude' => $meta['longitude'] ?? null,
                'remarks' => $meta['remarks'] ?? null,
                'proof_image_path' => $meta['proof_image_path'] ?? null,
                'is_public_visible' => (bool) ($meta['is_public_visible'] ?? true),
                'created_at' => now(),
            ]);

            AuditLogger::log(
                event: 'parcel_status_changed',
                module: 'parcels',
                model: $locked,
                oldValues: ['current_status' => $previous],
                newValues: ['current_status' => $newStatus, 'remarks' => $meta['remarks'] ?? null],
                description: "Parcel {$locked->tracking_number} moved from {$previous} to {$newStatus}",
                userId: $actor?->id,
                companyId: $locked->company_id,
                branchId: $history->branch_id,
            );

            return $history;
        });

        app(NotificationDispatcher::class)->dispatchParcelNotification($parcel->fresh(['merchant.user', 'customer.user']), 'parcel.status_changed', $newStatus);

        if ($parcel->merchant_id) {
            $wh = app(WebhookService::class);
            $payload = [
                'tracking_number' => $parcel->tracking_number,
                'status' => $newStatus,
                'cod_amount' => $parcel->cod_amount,
            ];
            $wh->dispatchMerchantEvent($parcel->company_id, (int) $parcel->merchant_id, 'parcel.status_changed', $payload, $parcel->id);
            if ($newStatus === 'Delivered') {
                $wh->dispatchMerchantEvent($parcel->company_id, (int) $parcel->merchant_id, 'parcel.delivered', $payload, $parcel->id);
            }
        }

        return $result;
    }
}
