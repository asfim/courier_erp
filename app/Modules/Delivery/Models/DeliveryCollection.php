<?php

namespace App\Modules\Delivery\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Parcel\Models\Parcel;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryCollection extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'branch_id',
        'parcel_id',
        'delivery_assignment_id',
        'delivery_agent_id',
        'expected_cod_amount',
        'collected_amount',
        'collection_type',
        'status',
        'idempotency_key',
        'collected_at',
    ];

    protected function casts(): array
    {
        return [
            'expected_cod_amount' => 'decimal:2',
            'collected_amount' => 'decimal:2',
            'collected_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'cod';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DeliveryAssignment::class, 'delivery_assignment_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_agent_id');
    }
}
