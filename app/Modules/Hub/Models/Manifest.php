<?php

namespace App\Modules\Hub\Models;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Manifest extends Model
{
    protected $fillable = [
        'company_id',
        'parcel_transfer_id',
        'manifest_number',
        'vehicle_number',
        'driver_name',
        'driver_phone',
        'total_parcels',
        'total_weight_kg',
        'generated_by',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'total_weight_kg' => 'decimal:3',
            'generated_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(ParcelTransfer::class, 'parcel_transfer_id');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ManifestItem::class);
    }
}
