<?php

namespace App\Modules\Integration\Services;

use App\Modules\Integration\Jobs\DeliverWebhookJob;
use App\Modules\Integration\Models\WebhookDelivery;
use App\Modules\Integration\Models\WebhookEndpoint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class WebhookService
{
    /**
     * Queue signed webhook deliveries for all active merchant endpoints subscribed to the event.
     *
     * @param  array<string, mixed>  $data
     */
    public function dispatchMerchantEvent(int $companyId, int $merchantId, string $eventName, array $data, ?int $parcelId = null): void
    {
        if (! Schema::hasTable('webhook_endpoints') || ! Schema::hasTable('webhook_deliveries')) {
            return;
        }

        $endpoints = WebhookEndpoint::query()
            ->where('company_id', $companyId)
            ->where('merchant_id', $merchantId)
            ->where('is_active', true)
            ->get();

        foreach ($endpoints as $endpoint) {
            $events = is_array($endpoint->subscribed_events) ? $endpoint->subscribed_events : [];
            if (! in_array($eventName, $events, true) && ! in_array('*', $events, true)) {
                continue;
            }

            $eventId = 'evt_'.Str::uuid();
            $payload = [
                'event_id' => $eventId,
                'event' => $eventName,
                'occurred_at' => now()->toIso8601String(),
                'merchant_id' => $merchantId,
                'data' => $data,
            ];

            $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $signature = hash_hmac('sha256', $encoded ?: '{}', $endpoint->signing_secret);

            $delivery = WebhookDelivery::create([
                'company_id' => $companyId,
                'webhook_endpoint_id' => $endpoint->id,
                'merchant_id' => $merchantId,
                'parcel_id' => $parcelId,
                'event_name' => $eventName,
                'event_id' => $eventId,
                'payload_json' => $payload,
                'signature' => $signature,
                'attempt_count' => 0,
                'max_attempts' => 3,
                'status' => 'pending',
            ]);

            DeliverWebhookJob::dispatch($delivery->id);
        }
    }

    public function attemptDelivery(WebhookDelivery $delivery): WebhookDelivery
    {
        $endpoint = $delivery->endpoint;
        if (! $endpoint || ! $endpoint->is_active) {
            $delivery->update([
                'status' => 'failed',
                'response_body' => 'Webhook endpoint inactive or deleted.',
            ]);

            return $delivery->fresh();
        }

        $attempt = $delivery->attempt_count + 1;
        $jsonBody = json_encode($delivery->payload_json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $signature = hash_hmac('sha256', $jsonBody, $endpoint->signing_secret);

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-CourierERP-Event' => $delivery->event_name,
                    'X-CourierERP-Event-Id' => $delivery->event_id,
                    'X-CourierERP-Signature' => $signature,
                ])
                ->withBody($jsonBody, 'application/json')
                ->post($endpoint->url);

            $ok = $response->successful();
            $delivery->update([
                'attempt_count' => $attempt,
                'signature' => $signature,
                'http_status' => $response->status(),
                'response_body' => substr($response->body(), 0, 1000),
                'status' => $ok ? 'delivered' : ($attempt >= $delivery->max_attempts ? 'failed' : 'retrying'),
                'delivered_at' => $ok ? now() : null,
                'next_retry_at' => $ok ? null : ($attempt < $delivery->max_attempts ? now()->addMinutes($attempt * 5) : null),
            ]);
        } catch (\Throwable $e) {
            $delivery->update([
                'attempt_count' => $attempt,
                'signature' => $signature,
                'http_status' => null,
                'response_body' => substr($e->getMessage(), 0, 1000),
                'status' => $attempt >= $delivery->max_attempts ? 'failed' : 'retrying',
                'next_retry_at' => $attempt < $delivery->max_attempts ? now()->addMinutes($attempt * 5) : null,
            ]);
        }

        return $delivery->fresh();
    }
}
