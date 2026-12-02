<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    use Auditable;

    public const VOUCHER_TYPES = [
        'journal' => 'Journal Voucher',
        'payment' => 'Payment Voucher',
        'receipt' => 'Receipt Voucher',
        'contra' => 'Contra Voucher',
        'auto_delivery' => 'Auto: Delivery Recognition',
        'auto_deposit' => 'Auto: Cash Deposit Verification',
        'auto_settlement' => 'Auto: Merchant Settlement Payout',
        'auto_income' => 'Auto: Operating Income',
        'auto_expense' => 'Auto: Operating Expense',
        'reversal' => 'Reversal Voucher',
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'fiscal_year_id',
        'accounting_period_id',
        'entry_number',
        'voucher_type',
        'entry_date',
        'reference_type',
        'reference_id',
        'idempotency_key',
        'description',
        'total_debit',
        'total_credit',
        'status',
        'reversed_entry_id',
        'reversal_reason',
        'created_by',
        'approved_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'total_debit' => 'decimal:2',
            'total_credit' => 'decimal:2',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $entry): void {
            $originalStatus = $entry->getOriginal('status');
            if (in_array($originalStatus, ['posted', 'reversed'], true)) {
                $dirtyKeys = array_diff(array_keys($entry->getDirty()), ['status', 'reversal_reason', 'updated_at']);
                if ($dirtyKeys !== [] || $originalStatus === 'reversed') {
                    throw new \LogicException('Posted or reversed journal entries are immutable and can only be reversed once.');
                }
            }
        });

        static::deleting(function (JournalEntry $entry): void {
            if (in_array($entry->status, ['posted', 'reversed'], true)) {
                throw new \LogicException('Posted journal entries cannot be deleted; create a reversal voucher instead.');
            }
        });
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

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class)->orderBy('id');
    }

    public function reversedEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversed_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where('company_id', $user->company_id ?? -1);
    }
}
