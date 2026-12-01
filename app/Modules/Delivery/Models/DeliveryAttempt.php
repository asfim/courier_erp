<?php

namespace App\Modules\Delivery\Models;

use App\Models\User;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryAttempt extends Model
{
    public $timestamps = false;

    public const FAILED_REASONS = [
        'Customer Not Available',
        'Phone Switched Off',
        'Wrong Address',
        'Customer Refused',
        'Customer Requested Later',
        'Product Damaged',
        'Other',
    ];

    protected $fillable = [
        'delivery_assignment_id',
        'parcel_id',
        'delivery_agent_id',
        'attempt_number',
        'outcome',
        'failed_reason',
        'next_reattempt_date',
        'latitude',
        'longitude',
        'remarks',
        'attempted_at',
    ];

    protected function casts(): array
    {
        return [
            'next_reattempt_date' => 'date',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'attempted_at' => 'datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DeliveryAssignment::class, 'delivery_assignment_id');
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_agent_id');
    }
}
