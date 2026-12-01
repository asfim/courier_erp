<?php

namespace App\Modules\Parcel\Models;

use App\Models\User;
use App\Modules\Hub\Models\Bag;
use App\Modules\Hub\Models\Hub;
use App\Modules\Hub\Models\ParcelTransfer;
use App\Modules\Organization\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelScan extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'parcel_id',
        'bag_id',
        'parcel_transfer_id',
        'branch_id',
        'hub_id',
        'scanned_by',
        'scan_type',
        'barcode_value',
        'scan_method',
        'idempotency_key',
        'remarks',
        'scanned_at',
    ];

    protected function casts(): array
    {
        return ['scanned_at' => 'datetime'];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function bag(): BelongsTo
    {
        return $this->belongsTo(Bag::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(ParcelTransfer::class, 'parcel_transfer_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function hub(): BelongsTo
    {
        return $this->belongsTo(Hub::class);
    }

    public function scanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }
}
