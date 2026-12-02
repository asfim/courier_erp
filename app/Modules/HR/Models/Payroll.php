<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use App\Modules\Accounting\Models\Expense;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payroll extends Model
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'branch_id',
        'employee_id',
        'payroll_number',
        'payroll_month',
        'basic_salary',
        'allowances',
        'delivery_commission',
        'pickup_commission',
        'bonus',
        'advance_deduction',
        'other_deductions',
        'net_salary',
        'status',
        'payment_method',
        'payment_reference',
        'expense_id',
        'approved_by',
        'paid_by',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'basic_salary' => 'decimal:2',
            'allowances' => 'decimal:2',
            'delivery_commission' => 'decimal:2',
            'pickup_commission' => 'decimal:2',
            'bonus' => 'decimal:2',
            'advance_deduction' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'net_salary' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function auditModule(): string
    {
        return 'hr';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where('company_id', $user->company_id ?? -1);
    }
}
