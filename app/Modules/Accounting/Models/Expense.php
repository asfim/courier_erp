<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use Auditable;

    public const CATEGORIES = [
        'fuel' => 'Fuel & Fleet Operations',
        'rider_allowance' => 'Rider Allowance & Commission',
        'office_rent' => 'Branch / Hub Rent',
        'utilities' => 'Utilities & Internet',
        'maintenance' => 'Equipment & Repairs',
        'marketing' => 'Marketing & Merchant Acquisition',
        'salary' => 'Salaries & Wages',
        'cash_shortage' => 'Cash Shortage & Discrepancy',
        'other' => 'Other Operating Expense',
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'expense_account_id',
        'payment_account_id',
        'journal_entry_id',
        'expense_number',
        'category',
        'expense_date',
        'amount',
        'reference',
        'description',
        'approval_status',
        'idempotency_key',
        'created_by',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function auditModule(): string
    {
        return 'accounting';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where('company_id', $user->company_id ?? -1);
    }
}
