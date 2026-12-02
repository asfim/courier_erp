<?php

namespace App\Modules\Integration\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Integration\Http\Resources\ParcelApiResource;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Parcel\Services\ChargeEstimatorService;
use App\Modules\Parcel\Services\ParcelBookingService;
use App\Modules\Settlement\Models\MerchantSettlement;
use App\Modules\Settlement\Services\SettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MerchantApiController extends Controller
{
    public function __construct(
        private readonly ParcelBookingService $bookingService,
        private readonly ChargeEstimatorService $estimator,
        private readonly SettlementService $settlementService,
    ) {}

    public function parcelsIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->can('parcels.view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $parcels = Parcel::query()
            ->accessibleBy($user)
            ->with(['charge', 'statusHistories'])
            ->when($request->filled('status'), fn ($q) => $q->where('current_status', $request->string('status')->toString()))
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'data' => ParcelApiResource::collection($parcels->items()),
            'meta' => [
                'current_page' => $parcels->currentPage(),
                'last_page' => $parcels->lastPage(),
                'total' => $parcels->total(),
            ],
        ]);
    }

    public function parcelStore(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->can('parcels.create')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:80'],
            'parcel_category' => ['nullable', Rule::in(array_keys(Parcel::CATEGORIES))],
            'booking_type' => ['nullable', Rule::in(array_keys(Parcel::BOOKING_TYPES))],
            'payment_type' => ['required', Rule::in(array_keys(Parcel::PAYMENT_TYPES))],
            'receiver_name' => ['required', 'string', 'max:150'],
            'receiver_phone' => ['required', 'string', 'max:30'],
            'receiver_address' => ['required', 'string', 'max:1000'],
            'receiver_area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'destination_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'product_description' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'weight_kg' => ['required', 'numeric', 'min:0.1', 'max:5000'],
            'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'product_value' => ['nullable', 'numeric', 'min:0'],
            'is_fragile' => ['nullable', 'boolean'],
            'packaging_required' => ['nullable', 'boolean'],
            'insurance_required' => ['nullable', 'boolean'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'special_instructions' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'merchant_id' => ['nullable', 'integer', 'exists:merchants,id'],
            'origin_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        /** @var Merchant|null $apiMerchant */
        $apiMerchant = $request->attributes->get('api_merchant');
        $merchant = $apiMerchant ?: ($user->hasRole('Merchant') ? $user->merchant : null);

        if ($merchant) {
            $companyId = $merchant->company_id;
            $originBranchId = $merchant->assigned_branch_id
                ?? Branch::query()->where('company_id', $companyId)->value('id');
            $merchantId = $merchant->id;
            $senderName = $merchant->business_name;
            $senderPhone = $merchant->phone;
            $senderAddress = $merchant->address;
        } else {
            $companyId = (int) $user->company_id;
            $originBranchId = (int) ($validated['origin_branch_id'] ?? $user->primary_branch_id ?? Branch::query()->where('company_id', $companyId)->value('id'));
            $merchantId = $validated['merchant_id'] ?? null;
            $senderName = $user->name;
            $senderPhone = $user->phone ?: '01700000000';
            $senderAddress = 'Origin Branch';
        }

        try {
            $parcel = $this->bookingService->book(array_merge($validated, [
                'company_id' => $companyId,
                'origin_branch_id' => $originBranchId,
                'merchant_id' => $merchantId,
                'sender_name' => $senderName,
                'sender_phone' => $senderPhone,
                'sender_address' => $senderAddress,
                'parcel_category' => $validated['parcel_category'] ?? 'regular',
                'booking_type' => $validated['booking_type'] ?? 'regular',
            ]), $user, 'api');
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Parcel booked successfully.',
            'data' => new ParcelApiResource($parcel),
        ], 201);
    }

    public function parcelShow(Request $request, string $trackingNumber): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->can('parcels.view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $parcel = Parcel::query()
            ->accessibleBy($user)
            ->where('tracking_number', $trackingNumber)
            ->with(['charge', 'statusHistories'])
            ->first();

        if (! $parcel) {
            return response()->json(['message' => 'Parcel not found in your authorized scope.'], 404);
        }

        return response()->json(['data' => new ParcelApiResource($parcel)]);
    }

    public function parcelCancel(Request $request, string $trackingNumber): JsonResponse
    {
        $user = $request->user();
        $parcel = Parcel::query()->accessibleBy($user)->where('tracking_number', $trackingNumber)->first();
        if (! $parcel) {
            return response()->json(['message' => 'Parcel not found.'], 404);
        }

        if (! $user->can('cancel', $parcel)) {
            return response()->json(['message' => 'Parcel cannot be cancelled in its current status or permission scope.'], 403);
        }

        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        try {
            $cancelled = $this->bookingService->cancel($parcel, $user, $validated['reason']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => new ParcelApiResource($cancelled->load(['charge', 'statusHistories']))]);
    }

    public function estimateCharge(Request $request): JsonResponse
    {
        $merchant = $request->attributes->get('api_merchant') ?: ($request->user()?->merchant ?? null);
        $input = $request->all();
        if (empty($input['company_id'])) {
            $input['company_id'] = $merchant?->company_id ?? $request->user()?->company_id;
        }

        return response()->json(['data' => $this->estimator->calculate($input, $merchant)]);
    }

    public function wallet(Request $request): JsonResponse
    {
        $user = $request->user();
        $merchant = $request->attributes->get('api_merchant') ?: ($user?->merchant ?? null);
        if (! $merchant) {
            return response()->json(['message' => 'Wallet endpoint is only available for merchant accounts.'], 403);
        }

        $wallet = $this->settlementService->getOrCreateWallet($merchant);

        return response()->json([
            'data' => [
                'merchant_code' => $merchant->merchant_code,
                'available_balance' => $wallet->available_balance,
                'pending_settlement_balance' => $wallet->pending_settlement_balance,
                'total_cod_credited' => $wallet->total_cod_credited,
                'total_charges_debited' => $wallet->total_charges_debited,
                'total_settled' => $wallet->total_settled,
                'recent_transactions' => $wallet->transactions()->limit(15)->get([
                    'transaction_number', 'transaction_type', 'direction', 'amount', 'balance_after', 'description', 'created_at',
                ]),
            ],
        ]);
    }

    public function settlements(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->can('settlements.view')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $settlements = MerchantSettlement::query()
            ->accessibleBy($user)
            ->latest('id')
            ->paginate(20);

        return response()->json(['data' => $settlements]);
    }
}
