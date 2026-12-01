<?php

namespace App\Modules\Hub\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Bag extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'origin_hub_id',
        'origin_branch_id',
        'destination_hub_id',
        'destination_branch_id',
        'bag_number',
        'seal_number',
        'parcel_count',
        'total_weight_kg',
        'status',
        'created_by',
        'sealed_at',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'total_weight_kg' => 'decimal:3',
            'sealed_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'hubs';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function originHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'origin_hub_id');
    }

    public function originBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'origin_branch_id');
    }

    public function destinationHub(): BelongsTo
    {
        return $this->belongsTo(Hub::class, 'destination_hub_id');
    }

    public function destinationBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'destination_branch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parcels(): BelongsToMany
    {
        return $this->belongsToMany(Parcel::class, 'bag_items')
            ->withPivot(['added_by', 'added_at', 'unpacked_at']);
    }
}
