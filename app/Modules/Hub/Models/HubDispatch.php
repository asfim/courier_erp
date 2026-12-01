<?php

namespace App\Modules\Hub\Models;

use App\Models\User;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HubDispatch extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'hub_id',
        'parcel_id',
        'parcel_transfer_id',
        'dispatched_by',
        'dispatched_at',
    ];

    protected function casts(): array
    {
        return ['dispatched_at' => 'datetime'];
    }

    public function hub(): BelongsTo
    {
        return $this->belongsTo(Hub::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }
}
