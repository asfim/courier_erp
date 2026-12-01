<?php

namespace App\Modules\Hub\Models;

use App\Models\User;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'parcel_transfer_id',
        'parcel_id',
        'bag_id',
        'dispatch_scanned_at',
        'dispatch_scanned_by',
        'receive_status',
        'received_at',
        'received_by',
        'damage_notes',
    ];

    protected function casts(): array
    {
        return [
            'dispatch_scanned_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(ParcelTransfer::class, 'parcel_transfer_id');
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function bag(): BelongsTo
    {
        return $this->belongsTo(Bag::class);
    }

    public function dispatchScanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatch_scanned_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
