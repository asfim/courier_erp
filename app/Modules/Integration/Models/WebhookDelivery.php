<?php

namespace App\Modules\Integration\Models;

use App\Modules\Merchant\Models\Merchant;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    protected $fillable = [
        'company_id',
        'webhook_endpoint_id',
        'merchant_id',
        'parcel_id',
        'event_name',
        'event_id',
        'payload_json',
        'signature',
        'attempt_count',
        'max_attempts',
        'http_status',
        'response_body',
        'status',
        'next_retry_at',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'payload_json' => 'array',
            'next_retry_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }
}
