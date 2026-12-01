<?php

namespace App\Modules\Parcel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicTrackingController extends Controller
{
    public function index(Request $request): View
    {
        $trackingNumber = strtoupper(trim($request->string('tracking_number')->toString()));
        $result = null;
        $notFound = false;

        if ($trackingNumber !== '') {
            $result = $this->findSanitizedTracking($trackingNumber);
            $notFound = $result === null;
        }

        return view('modules.parcel.public-track', compact('trackingNumber', 'result', 'notFound'));
    }

    public function show(string $trackingNumber): View
    {
        $clean = strtoupper(trim($trackingNumber));
        $result = $this->findSanitizedTracking($clean);
        $notFound = $result === null;

        return view('modules.parcel.public-track', [
            'trackingNumber' => $clean,
            'result' => $result,
            'notFound' => $notFound,
        ]);
    }

    /**
     * Return strictly masked tracking data without exposing personal names, phones, addresses, or COD financials.
     *
     * @return array<string, mixed>|null
     */
    private function findSanitizedTracking(string $trackingNumber): ?array
    {
        $parcel = Parcel::query()
            ->with([
                'originBranch:id,name,district',
                'destinationBranch:id,name,district',
                'senderDistrict:id,name',
                'receiverDistrict:id,name',
                'statusHistories' => fn ($q) => $q->where('is_public_visible', true)->with('branch:id,name,district'),
            ])
            ->where('tracking_number', $trackingNumber)
            ->first();

        if (! $parcel) {
            return null;
        }

        return [
            'tracking_number' => $parcel->tracking_number,
            'current_status' => $parcel->current_status,
            'booking_type' => Parcel::BOOKING_TYPES[$parcel->booking_type] ?? $parcel->booking_type,
            'parcel_category' => Parcel::CATEGORIES[$parcel->parcel_category] ?? $parcel->parcel_category,
            'weight_kg' => $parcel->weight_kg,
            'origin_city' => $parcel->senderDistrict?->name ?? $parcel->originBranch?->district ?? $parcel->originBranch?->name ?? 'Origin Hub',
            'destination_city' => $parcel->receiverDistrict?->name ?? $parcel->destinationBranch?->district ?? $parcel->destinationBranch?->name ?? 'Destination Hub',
            'booked_at' => $parcel->created_at?->format('d M Y, h:i A'),
            'delivered_at' => $parcel->delivered_at?->format('d M Y, h:i A'),
            'timeline' => $parcel->statusHistories->map(fn ($item) => [
                'status' => $item->new_status,
                'location' => $item->branch?->district ?? $item->branch?->name ?? 'Logistics Facility',
                'timestamp' => $item->created_at?->format('d M Y, h:i A'),
                'remarks' => $item->remarks,
            ])->all(),
        ];
    }
}
