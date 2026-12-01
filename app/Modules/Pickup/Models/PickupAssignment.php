<?php

namespace App\Modules\Pickup\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickupAssignment extends Model
{
    protected $fillable = [
        'pickup_request_id',
        'pickup_agent_id',
        'assigned_by',
        'route_name',
        'status',
        'assigned_at',
        'accepted_at',
        'completed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function pickupRequest(): BelongsTo
    {
        return $this->belongsTo(PickupRequest::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pickup_agent_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
