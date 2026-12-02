<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Delivery\Models\DeliveryAssignment;
use App\Modules\HR\Models\Attendance;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeAdvance;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\Payroll;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Pickup\Models\PickupRequest;
use App\Support\Money\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HrPayrollService
{
    public function __construct(
        private readonly AccountingService $accountingService,
    ) {}

    public function resolveOrCreateEmployeeForUser(User $user): Employee
    {
        if ($existing = Employee::query()->where('user_id', $user->id)->first()) {
            return $existing;
        }

        $companyId = (int) ($user->company_id ?? 0);
        if (! $companyId) {
            throw new \DomainException('User account is not assigned to a company.');
        }

        $prefix = 'EMP-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);
        $code = $user->employee_code ?: $prefix;
        while (Employee::query()->where('company_id', $companyId)->where('employee_code', $code)->exists()) {
            $code = $prefix.'-'.random_int(10, 99);
        }

        return Employee::create([
            'company_id' => $companyId,
            'branch_id' => $user->primary_branch_id,
            'department_id' => $user->department_id,
            'user_id' => $user->id,
            'employee_code' => $code,
            'full_name' => $user->name,
            'phone' => $user->phone ?: '01700000000',
            'email' => $user->email,
            'joining_date' => now()->toDateString(),
            'status' => 'active',
        ]);
    }

    public function checkIn(Employee $employee, User $actor, ?string $notes = null): Attendance
    {
        $today = now()->toDateString();

        return DB::transaction(function () use ($employee, $actor, $today, $notes): Attendance {
            $existing = Attendance::query()
                ->where('employee_id', $employee->id)
                ->whereDate('attendance_date', $today)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->check_in_at) {
                throw new \DomainException("Attendance check-in already recorded for {$today}.");
            }

            $now = now();
            $status = 'present';
            if ($employee->workShift) {
                $shiftStart = Carbon::parse($today.' '.$employee->workShift->start_time);
                if ($now->gt($shiftStart->copy()->addMinutes((int) $employee->workShift->grace_minutes))) {
                    $status = 'late';
                }
            }

            return Attendance::query()->updateOrCreate(
                ['employee_id' => $employee->id, 'attendance_date' => $today],
                [
                    'company_id' => $employee->company_id,
                    'branch_id' => $employee->branch_id,
                    'check_in_at' => $now,
                    'status' => $status,
                    'notes' => $notes,
                    'recorded_by' => $actor->id,
                ],
            );
        });
    }

    public function checkOut(Employee $employee, User $actor, ?string $notes = null): Attendance
    {
        $today = now()->toDateString();

        return DB::transaction(function () use ($employee, $today, $notes): Attendance {
            /** @var Attendance|null $att */
            $att = Attendance::query()
                ->where('employee_id', $employee->id)
                ->whereDate('attendance_date', $today)
                ->lockForUpdate()
                ->first();

            if (! $att || ! $att->check_in_at) {
                throw new \DomainException("Cannot check out without checking in first for {$today}.");
            }

            if ($att->check_out_at) {
                throw new \DomainException("Attendance check-out already recorded for {$today}.");
            }

            $now = now();
            $hours = round(max(0, $att->check_in_at->diffInMinutes($now)) / 60, 2);

            $att->update([
                'check_out_at' => $now,
                'worked_hours' => number_format($hours, 2, '.', ''),
                'notes' => $notes ?: $att->notes,
            ]);

            return $att->fresh();
        });
    }

    public function approveLeave(LeaveRequest $leave, User $actor, bool $approved, ?string $rejectionReason = null): LeaveRequest
    {
        return DB::transaction(function () use ($leave, $actor, $approved, $rejectionReason): LeaveRequest {
            /** @var LeaveRequest $locked */
            $locked = LeaveRequest::query()->lockForUpdate()->findOrFail($leave->id);
            if ($locked->status !== 'pending') {
                throw new \DomainException('Only pending leave requests can be approved or rejected.');
            }

            $locked->update([
                'status' => $approved ? 'approved' : 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejection_reason' => $approved ? null : ($rejectionReason ?: 'Rejected by HR'),
            ]);

            AuditLogger::log('leave_reviewed', 'hr', $locked, null, ['status' => $locked->status], "Leave request {$locked->status}", $actor->id);

            return $locked->fresh();
        });
    }

    /**
     * Issue a salary advance / loan tracked for automatic monthly payroll installment recovery.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAdvance(Employee $employee, User $actor, array $data): EmployeeAdvance
    {
        $amount = Money::normalize($data['amount']);
        if (Money::compare($amount, '0.00') <= 0) {
            throw new \DomainException('Advance amount must be greater than zero.');
        }

        $installment = Money::normalize($data['monthly_installment'] ?? $amount);
        if (Money::compare($installment, $amount) > 0) {
            $installment = $amount;
        }

        $prefix = 'ADV-'.now()->format('Ymd');
        $seq = (int) EmployeeAdvance::query()->where('advance_number', 'like', $prefix.'-%')->count() + 1;
        $advNo = sprintf('%s-%06d', $prefix, $seq);
        while (EmployeeAdvance::query()->where('advance_number', $advNo)->exists()) {
            $seq++;
            $advNo = sprintf('%s-%06d', $prefix, $seq);
        }

        $adv = EmployeeAdvance::create([
            'company_id' => $employee->company_id,
            'employee_id' => $employee->id,
            'advance_number' => $advNo,
            'amount' => $amount,
            'deducted_amount' => '0.00',
            'remaining_amount' => $amount,
            'monthly_installment' => $installment,
            'issued_date' => $data['issued_date'] ?? now()->toDateString(),
            'reason' => $data['reason'] ?? null,
            'status' => 'active',
            'approved_by' => $actor->id,
        ]);

        AuditLogger::log('employee_advance_issued', 'hr', $adv, null, ['amount' => $amount], "Issued salary advance {$advNo} to {$employee->full_name}", $actor->id);

        return $adv;
    }

    /**
     * Compute monthly commissions earned by a linked User across Delivery & Pickup modules.
     *
     * @return array{delivery_commission: string, pickup_commission: string}
     */
    public function computeUserMonthlyCommissions(int $userId, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $delComm = '0.00';
        if (Schema::hasTable('delivery_assignments')) {
            $raw = DeliveryAssignment::query()
                ->where('delivery_agent_id', $userId)
                ->whereIn('status', ['delivered', 'partial_delivered'])
                ->where('completed_at', '>=', $start)
                ->where('completed_at', '<=', $end)
                ->sum('delivery_commission');
            $delComm = number_format((float) $raw, 2, '.', '');
        }

        $pickComm = '0.00';
        if (Schema::hasTable('pickup_requests') && Schema::hasTable('pickup_assignments')) {
            $rawPick = PickupRequest::query()
                ->whereHas('assignments', fn ($q) => $q->where('pickup_agent_id', $userId))
                ->whereIn('status', ['picked_up', 'received_at_branch'])
                ->whereDate('scheduled_date', '>=', $start->toDateString())
                ->whereDate('scheduled_date', '<=', $end->toDateString())
                ->sum('pickup_commission');
            $pickComm = number_format((float) $rawPick, 2, '.', '');
        }

        return [
            'delivery_commission' => $delComm,
            'pickup_commission' => $pickComm,
        ];
    }

    /**
     * Generate a monthly payroll slip integrating base salary, allowances, rider commissions, and advance installments.
     *
     * @param  array<string, mixed>  $meta
     */
    public function generateMonthlyPayroll(Employee $employee, string $month, User $actor, array $meta = []): Payroll
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            throw new \DomainException('Payroll month must be in YYYY-MM format.');
        }

        return DB::transaction(function () use ($employee, $month, $actor, $meta): Payroll {
            if (Payroll::query()->where('employee_id', $employee->id)->where('payroll_month', $month)->exists()) {
                throw new \DomainException("Payroll for {$employee->full_name} in {$month} already exists.");
            }

            $comm = $employee->user_id
                ? $this->computeUserMonthlyCommissions((int) $employee->user_id, $month)
                : ['delivery_commission' => '0.00', 'pickup_commission' => '0.00'];

            $basic = Money::normalize($employee->basic_salary ?? '0.00');
            $allowances = Money::add($employee->house_allowance ?? '0.00', $employee->transport_allowance ?? '0.00');
            $delComm = $comm['delivery_commission'];
            $pickComm = $comm['pickup_commission'];
            $bonus = Money::normalize($meta['bonus'] ?? '0.00');
            $otherDed = Money::normalize($meta['other_deductions'] ?? '0.00');

            // Planned advance recovery based on active advances
            $advDed = '0.00';
            if (! isset($meta['advance_deduction']) || $meta['advance_deduction'] === '') {
                $activeAdvances = EmployeeAdvance::query()
                    ->where('employee_id', $employee->id)
                    ->where('status', 'active')
                    ->where('remaining_amount', '>', 0)
                    ->get();
                foreach ($activeAdvances as $adv) {
                    $inst = Money::compare($adv->monthly_installment, '0.00') > 0
                        ? $adv->monthly_installment
                        : $adv->remaining_amount;
                    $chunk = Money::compare($inst, $adv->remaining_amount) > 0 ? $adv->remaining_amount : $inst;
                    $advDed = Money::add($advDed, $chunk);
                }
            } else {
                $advDed = Money::normalize($meta['advance_deduction']);
            }

            $gross = Money::add(
                Money::add($basic, $allowances),
                Money::add(Money::add($delComm, $pickComm), $bonus),
            );
            $totalDed = Money::add($advDed, $otherDed);
            $net = Money::sub($gross, $totalDed);
            if (Money::compare($net, '0.00') < 0) {
                $net = '0.00';
            }

            $prefix = 'PRL-'.str_replace('-', '', $month);
            $seq = (int) Payroll::query()->where('payroll_number', 'like', $prefix.'-%')->count() + 1;
            $prlNo = sprintf('%s-%06d', $prefix, $seq);
            while (Payroll::query()->where('payroll_number', $prlNo)->exists()) {
                $seq++;
                $prlNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $payroll = Payroll::create([
                'company_id' => $employee->company_id,
                'branch_id' => $employee->branch_id,
                'employee_id' => $employee->id,
                'payroll_number' => $prlNo,
                'payroll_month' => $month,
                'basic_salary' => $basic,
                'allowances' => $allowances,
                'delivery_commission' => $delComm,
                'pickup_commission' => $pickComm,
                'bonus' => $bonus,
                'advance_deduction' => $advDed,
                'other_deductions' => $otherDed,
                'net_salary' => $net,
                'status' => 'draft',
                'payment_method' => $meta['payment_method'] ?? 'bank_transfer',
                'notes' => $meta['notes'] ?? null,
            ]);

            AuditLogger::log('payroll_generated', 'hr', $payroll, null, ['month' => $month, 'net_salary' => $net], "Generated payroll {$prlNo} for {$employee->full_name}", $actor->id);

            return $payroll->load('employee');
        });
    }

    public function approvePayroll(Payroll $payroll, User $actor): Payroll
    {
        return DB::transaction(function () use ($payroll, $actor): Payroll {
            /** @var Payroll $locked */
            $locked = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);
            if ($locked->status !== 'draft') {
                throw new \DomainException('Only draft payroll slips can be approved.');
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
            ]);

            return $locked->fresh('employee');
        });
    }

    /**
     * Disburse approved payroll, update employee advance balances FIFO, and post Accounting Salary Expense.
     *
     * @param  array<string, mixed>  $data
     */
    public function payPayroll(Payroll $payroll, User $actor, array $data): Payroll
    {
        return DB::transaction(function () use ($payroll, $actor, $data): Payroll {
            /** @var Payroll $locked */
            $locked = Payroll::query()->with('employee')->lockForUpdate()->findOrFail($payroll->id);
            if ($locked->status !== 'approved') {
                throw new \DomainException('Only approved payroll records can be paid.');
            }

            // Deduct recovered advance amount FIFO across active advances
            $remainingToApply = Money::normalize($locked->advance_deduction);
            if (Money::compare($remainingToApply, '0.00') > 0) {
                $advances = EmployeeAdvance::query()
                    ->where('employee_id', $locked->employee_id)
                    ->where('status', 'active')
                    ->where('remaining_amount', '>', 0)
                    ->lockForUpdate()
                    ->orderBy('issued_date')
                    ->get();

                foreach ($advances as $adv) {
                    if (Money::compare($remainingToApply, '0.00') <= 0) {
                        break;
                    }
                    $apply = Money::compare($remainingToApply, $adv->remaining_amount) > 0
                        ? $adv->remaining_amount
                        : $remainingToApply;

                    $newRem = Money::sub($adv->remaining_amount, $apply);
                    $adv->update([
                        'deducted_amount' => Money::add($adv->deducted_amount, $apply),
                        'remaining_amount' => $newRem,
                        'status' => Money::compare($newRem, '0.00') === 0 ? 'settled' : 'active',
                    ]);
                    $remainingToApply = Money::sub($remainingToApply, $apply);
                }
            }

            $method = $data['payment_method'] ?? $locked->payment_method;
            $expenseId = $locked->expense_id;

            if (Money::compare($locked->net_salary, '0.00') > 0 && Schema::hasTable('expenses') && Schema::hasTable('accounts')) {
                $accounts = $this->accountingService->ensureChartInitialized($locked->company_id);
                $expense = $this->accountingService->recordExpense([
                    'company_id' => $locked->company_id,
                    'branch_id' => $locked->branch_id,
                    'category' => 'salary',
                    'expense_date' => now()->toDateString(),
                    'amount' => $locked->net_salary,
                    'expense_account_id' => $accounts['5040']->id,
                    'payment_account_id' => $method === 'cash' ? $accounts['1020']->id : $accounts['1030']->id,
                    'reference' => $data['payment_reference'] ?? $locked->payroll_number,
                    'description' => "Payroll {$locked->payroll_number} ({$locked->payroll_month}) - {$locked->employee->full_name}",
                    'idempotency_key' => "exp-prl:{$locked->id}",
                ], $actor);
                $expenseId = $expense->id;
            }

            $locked->update([
                'status' => 'paid',
                'payment_method' => $method,
                'payment_reference' => $data['payment_reference'],
                'expense_id' => $expenseId,
                'paid_by' => $actor->id,
                'paid_at' => now(),
            ]);

            AuditLogger::log('payroll_paid', 'hr', $locked, null, ['net_salary' => $locked->net_salary, 'ref' => $data['payment_reference']], "Disbursed {$locked->payroll_number}", $actor->id);

            return $locked->fresh(['employee', 'expense']);
        });
    }
}
