<?php

namespace App\Modules\Parcel\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelStatusHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'parcel_id',
        'previous_status',
        'new_status',
        'updated_by',
        'branch_id',
        'hub_id',
        'latitude',
        'longitude',
        'remarks',
        'proof_image_path',
        'is_public_visible',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_public_visible' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Parcel status history is immutable and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Parcel status history is immutable and cannot be deleted.');
        });
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
