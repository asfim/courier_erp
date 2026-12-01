<?php

namespace App\Modules\Location\Models;

use App\Modules\Organization\Models\Branch;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Area extends Model
{
    use Auditable;

    protected $fillable = [
        'upazila_id',
        'delivery_zone_id',
        'branch_id',
        'name',
        'postal_code',
        'latitude',
        'longitude',
        'is_remote',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_remote' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function auditModule(): string
    {
        return 'locations';
    }

    public function upazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class);
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
