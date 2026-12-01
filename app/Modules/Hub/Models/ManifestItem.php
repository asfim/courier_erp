<?php

namespace App\Modules\Hub\Models;

use App\Modules\Parcel\Models\Parcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManifestItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'manifest_id',
        'parcel_id',
        'tracking_number',
        'destination_branch_name',
        'weight_kg',
        'cod_amount',
    ];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'decimal:3',
            'cod_amount' => 'decimal:2',
        ];
    }

    public function manifest(): BelongsTo
    {
        return $this->belongsTo(Manifest::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }
}
