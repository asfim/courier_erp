<?php

namespace App\Modules\Integration\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Integration\Http\Resources\ParcelApiResource;
use App\Modules\Integration\Models\WebhookEndpoint;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Branch;
use App\Modules\Parcel\Services\ParcelBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EcommerceWebhookController extends Controller
{
    public function __construct(
        private readonly ParcelBookingService $bookingService,
    ) {}

    public function woocommerce(Request $request, string $merchantCode): JsonResponse
    {
        return $this->handlePlatformWebhook($request, $merchantCode, 'woocommerce', 'X-WC-Webhook-Signature');
    }

    public function shopify(Request $request, string $merchantCode): JsonResponse
    {
        return $this->handlePlatformWebhook($request, $merchantCode, 'shopify', 'X-Shopify-Hmac-Sha256');
    }

    private function handlePlatformWebhook(Request $request, string $merchantCode, string $platform, string $sigHeader): JsonResponse
    {
        $merchant = Merchant::query()
            ->with('user')
            ->where('merchant_code', $merchantCode)
            ->where('status', 'active')
            ->first();

        if (! $merchant || ! $merchant->user) {
            return response()->json(['message' => 'Merchant not found or inactive.'], 404);
        }

        $providedSig = trim((string) $request->header($sigHeader, ''));
        if ($providedSig === '') {
            return response()->json(['message' => "Missing {$sigHeader} signature header."], 401);
        }

        $rawBody = $request->getContent();
        $secrets = WebhookEndpoint::query()
            ->where('merchant_id', $merchant->id)
            ->where('is_active', true)
            ->pluck('signing_secret')
            ->all();

        $verified = false;
        foreach ($secrets as $secret) {
            $expectedBase64 = base64_encode(hash_hmac('sha256', $rawBody, (string) $secret, true));
            $expectedHex = hash_hmac('sha256', $rawBody, (string) $secret);
            if (hash_equals($expectedBase64, $providedSig) || hash_equals($expectedHex, $providedSig)) {
                $verified = true;
                break;
            }
        }

        if (! $verified) {
            return response()->json(['message' => 'Invalid webhook HMAC signature.'], 401);
        }

        $data = $request->json()->all();
        $orderId = (string) ($data['id'] ?? $data['order_number'] ?? uniqid());

        if ($platform === 'woocommerce') {
            $ship = $data['shipping'] ?? ($data['billing'] ?? []);
            $name = trim(($ship['first_name'] ?? '').' '.($ship['last_name'] ?? '')) ?: 'WooCommerce Customer';
            $phone = $ship['phone'] ?? ($data['billing']['phone'] ?? '01700000000');
            $address = trim(($ship['address_1'] ?? '').' '.($ship['city'] ?? '')) ?: 'Customer Address';
            $paymentMethod = strtolower((string) ($data['payment_method'] ?? 'cod'));
            $isCod = $paymentMethod === 'cod';
            $total = (float) ($data['total'] ?? 0);
            $itemsDesc = collect($data['line_items'] ?? [])->pluck('name')->filter()->implode(', ') ?: "Woo Order #{$orderId}";
        } else {
            $ship = $data['shipping_address'] ?? ($data['customer']['default_address'] ?? []);
            $name = $ship['name'] ?? ($data['customer']['first_name'] ?? 'Shopify Customer');
            $phone = $ship['phone'] ?? ($data['phone'] ?? '01700000000');
            $address = trim(($ship['address1'] ?? '').' '.($ship['city'] ?? '')) ?: 'Customer Address';
            $gateway = strtolower((string) ($data['gateway'] ?? ($data['payment_gateway_names'][0] ?? 'cod')));
            $isCod = str_contains($gateway, 'cod') || str_contains($gateway, 'cash');
            $total = (float) ($data['total_price'] ?? 0);
            $itemsDesc = collect($data['line_items'] ?? [])->pluck('title')->filter()->implode(', ') ?: "Shopify Order #{$orderId}";
        }

        $originBranchId = $merchant->assigned_branch_id
            ?? Branch::query()->where('company_id', $merchant->company_id)->value('id');

        $parcel = $this->bookingService->book([
            'company_id' => $merchant->company_id,
            'origin_branch_id' => $originBranchId,
            'merchant_id' => $merchant->id,
            'invoice_number' => strtoupper(substr($platform, 0, 3))."-{$orderId}",
            'booking_type' => 'regular',
            'payment_type' => $isCod ? 'cod' : 'prepaid',
            'sender_name' => $merchant->business_name,
            'sender_phone' => $merchant->phone,
            'sender_address' => $merchant->address,
            'receiver_name' => $name,
            'receiver_phone' => (string) $phone,
            'receiver_address' => $address,
            'product_description' => substr($itemsDesc, 0, 250),
            'weight_kg' => 1.0,
            'cod_amount' => $isCod ? $total : 0,
            'idempotency_key' => "{$platform}-{$merchant->id}-{$orderId}",
        ], $merchant->user, $platform);

        return response()->json([
            'message' => ucfirst($platform).' order synced cleanly.',
            'data' => new ParcelApiResource($parcel),
        ], 201);
    }
}
