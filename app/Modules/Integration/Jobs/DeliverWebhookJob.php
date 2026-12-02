<?php

namespace App\Modules\Integration\Jobs;

use App\Modules\Integration\Models\WebhookDelivery;
use App\Modules\Integration\Services\WebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeliverWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $deliveryId,
    ) {}

    public function handle(WebhookService $webhookService): void
    {
        $delivery = WebhookDelivery::query()->with('endpoint')->find($this->deliveryId);
        if (! $delivery || $delivery->status === 'delivered') {
            return;
        }

        $webhookService->attemptDelivery($delivery);
    }
}
