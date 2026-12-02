<?php

namespace App\Modules\HR\Models;

use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeAdvance extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'employee_id',
        'advance_number',
        'amount',
        'deducted_amount',
        'remaining_amount',
        'monthly_installment',
        'issued_date',
        'reason',
        'status',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'deducted_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'monthly_installment' => 'decimal:2',
            'issued_date' => 'date',
        ];
    }

    public function auditModule(): string
    {
        return 'hr';
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
