<?php

namespace App\Modules\Delivery\Models;

use App\Models\User;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProofOfDelivery extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'delivery_assignment_id',
        'parcel_id',
        'delivery_agent_id',
        'receiver_name',
        'receiver_relation',
        'otp_verified',
        'signature_data',
        'signature_path',
        'photo_path',
        'latitude',
        'longitude',
        'remarks',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'otp_verified' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'delivered_at' => 'datetime',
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
