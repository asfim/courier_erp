<?php

namespace App\Modules\Integration\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\Delivery\Models\DeliveryCollection;
use App\Modules\Delivery\Models\ProofOfDelivery;
use App\Modules\Delivery\Services\DeliveryService;
use App\Modules\Parcel\Models\ParcelScan;
use App\Modules\Parcel\Services\ScanService;
use App\Modules\Pickup\Models\PickupRequest;
use App\Modules\Pickup\Services\PickupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PwaSyncController extends Controller
{
    public function __construct(
        private readonly ScanService $scanService,
        private readonly DeliveryService $deliveryService,
        private readonly PickupService $pickupService,
    ) {}

    public function offline(): View
    {
        return view('offline');
    }

    public function sync(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'actions' => ['required', 'array', 'max:100'],
            'actions.*.type' => ['required', 'in:parcel_scan,delivery_confirm,delivery_failed,pickup_collect'],
            'actions.*.idempotency_key' => ['required', 'string', 'max:100'],
            'actions.*.payload' => ['required', 'array'],
        ]);

        $results = [];

        foreach ($validated['actions'] as $action) {
            $key = $action['idempotency_key'];
            $type = $action['type'];
            $payload = $action['payload'];
            $cacheKey = "pwa_idem:{$type}:{$user->id}:{$key}";

            try {
                if ($type === 'parcel_scan') {
                    if (! $user->can('parcels.receive') && ! $user->can('hubs.receive') && ! $user->can('hubs.dispatch')) {
                        $results[] = ['idempotency_key' => $key, 'status' => 'error', 'message' => 'Forbidden for scan action.'];
                        continue;
                    }

                    if (ParcelScan::query()->where('idempotency_key', $key)->exists()) {
                        $results[] = ['idempotency_key' => $key, 'status' => 'duplicate', 'message' => 'Already synced.'];
                        continue;
                    }

                    $scan = $this->scanService->scanParcel(
                        (string) ($payload['barcode_value'] ?? ''),
                        (string) ($payload['scan_type'] ?? ''),
                        $user,
                        array_merge($payload, ['idempotency_key' => $key, 'scan_method' => $payload['scan_method'] ?? 'manual']),
                    );

                    $results[] = ['idempotency_key' => $key, 'status' => 'synced', 'message' => "Scan synced ({$scan->scan_type})."];
                } elseif ($type === 'delivery_confirm') {
                    if (! $user->can('deliveries.edit')) {
                        $results[] = ['idempotency_key' => $key, 'status' => 'error', 'message' => 'Forbidden for delivery confirm.'];
                        continue;
                    }

                    if (Cache::has($cacheKey) || DeliveryCollection::query()->where('idempotency_key', $key)->exists()) {
                        $results[] = ['idempotency_key' => $key, 'status' => 'duplicate', 'message' => 'Already synced.'];
                        continue;
                    }

                    $assignment = DeliveryAssignment::query()
                        ->accessibleBy($user)
                        ->findOrFail((int) ($payload['assignment_id'] ?? 0));

                    if (ProofOfDelivery::query()->where('delivery_assignment_id', $assignment->id)->exists()) {
                        Cache::put($cacheKey, true, now()->addDays(7));
                        $results[] = ['idempotency_key' => $key, 'status' => 'duplicate', 'message' => 'Delivery already confirmed.'];
                        continue;
                    }

                    $this->deliveryService->confirmDelivery($assignment, $user, array_merge($payload, ['idempotency_key' => $key]));
                    Cache::put($cacheKey, true, now()->addDays(7));
                    $results[] = ['idempotency_key' => $key, 'status' => 'synced', 'message' => 'Delivery POD confirmed.'];
                } elseif ($type === 'delivery_failed') {
                    if (! $user->can('deliveries.edit')) {
                        $results[] = ['idempotency_key' => $key, 'status' => 'error', 'message' => 'Forbidden for delivery failed.'];
                        continue;
                    }

                    if (Cache::has($cacheKey)) {
                        $results[] = ['idempotency_key' => $key, 'status' => 'duplicate', 'message' => 'Already synced.'];
                        continue;
                    }

                    $assignment = DeliveryAssignment::query()
                        ->accessibleBy($user)
                        ->findOrFail((int) ($payload['assignment_id'] ?? 0));

                    $this->deliveryService->markFailed($assignment, $user, $payload);
                    Cache::put($cacheKey, true, now()->addDays(7));
                    $results[] = ['idempotency_key' => $key, 'status' => 'synced', 'message' => 'Delivery failure attempt recorded.'];
                } elseif ($type === 'pickup_collect') {
                    if (! $user->can('pickups.receive')) {
                        $results[] = ['idempotency_key' => $key, 'status' => 'error', 'message' => 'Forbidden for pickup collection.'];
                        continue;
                    }

                    if (Cache::has($cacheKey)) {
                        $results[] = ['idempotency_key' => $key, 'status' => 'duplicate', 'message' => 'Already synced.'];
                        continue;
                    }

                    $pickup = PickupRequest::query()
                        ->accessibleBy($user)
                        ->findOrFail((int) ($payload['pickup_request_id'] ?? 0));

                    if ($pickup->status === 'picked_up') {
                        Cache::put($cacheKey, true, now()->addDays(7));
                        $results[] = ['idempotency_key' => $key, 'status' => 'duplicate', 'message' => 'Pickup already collected.'];
                        continue;
                    }

                    $this->pickupService->completePickup($pickup, $user, $payload);
                    Cache::put($cacheKey, true, now()->addDays(7));
                    $results[] = ['idempotency_key' => $key, 'status' => 'synced', 'message' => 'Pickup collection completed.'];
                }
            } catch (\Throwable $e) {
                $results[] = ['idempotency_key' => $key, 'status' => 'error', 'message' => $e->getMessage()];
            }
        }

        return response()->json(['results' => $results]);
    }
}
