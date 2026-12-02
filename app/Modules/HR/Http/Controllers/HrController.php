<?php

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\HR\Models\Attendance;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeAdvance;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\Payroll;
use App\Modules\HR\Models\WorkShift;
use App\Modules\HR\Services\HrPayrollService;
use App\Modules\Identity\Services\AccessScopeService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HrController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly HrPayrollService $hrService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Employee::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $employees = Employee::query()
            ->accessibleBy($user)
            ->where('company_id', $companyId)
            ->with(['branch:id,name', 'department:id,name', 'designation:id,title', 'workShift:id,name', 'user:id,email'])
            ->orderBy('full_name')
            ->get();

        $designations = Designation::query()->where('company_id', $companyId)->orderBy('title')->get();
        $shifts = WorkShift::query()->where('company_id', $companyId)->orderBy('name')->get();
        $holidays = Holiday::query()->where('company_id', $companyId)->orderBy('holiday_date')->get();

        $todayAttendances = Attendance::query()
            ->where('company_id', $companyId)
            ->whereDate('attendance_date', now()->toDateString())
            ->with('employee:id,employee_code,full_name')
            ->get();

        $leaves = LeaveRequest::query()
            ->where('company_id', $companyId)
            ->with(['employee:id,employee_code,full_name', 'approver:id,name'])
            ->latest('id')
            ->limit(25)
            ->get();

        $advances = EmployeeAdvance::query()
            ->where('company_id', $companyId)
            ->with('employee:id,employee_code,full_name')
            ->latest('id')
            ->limit(25)
            ->get();

        $payrolls = Payroll::query()
            ->accessibleBy($user)
            ->where('company_id', $companyId)
            ->with(['employee:id,employee_code,full_name', 'expense:id,expense_number'])
            ->latest('id')
            ->limit(30)
            ->get();

        $branches = Branch::query()->where('company_id', $companyId)->orderBy('name')->get();
        $departments = Department::query()->where('company_id', $companyId)->orderBy('name')->get();
        $unlinkedStaff = User::query()
            ->where('company_id', $companyId)
            ->where('user_type', 'staff')
            ->whereDoesntHave('employee')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone']);

        return view('modules.hr.index', compact(
            'companyId',
            'employees',
            'designations',
            'shifts',
            'holidays',
            'todayAttendances',
            'leaves',
            'advances',
            'payrolls',
            'branches',
            'departments',
            'unlinkedStaff',
        ));
    }

    public function storeEmployee(Request $request): RedirectResponse
    {
        $this->authorize('create', Employee::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'work_shift_id' => ['nullable', 'integer', 'exists:work_shifts,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id', 'unique:employees,user_id'],
            'employee_code' => ['required', 'string', 'max:40', Rule::unique('employees', 'employee_code')->where('company_id', $companyId)],
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'joining_date' => ['required', 'date'],
            'basic_salary' => ['required', 'numeric', 'min:0'],
            'house_allowance' => ['nullable', 'numeric', 'min:0'],
            'transport_allowance' => ['nullable', 'numeric', 'min:0'],
            'employment_type' => ['required', 'in:full_time,part_time,contract,commission'],
        ]);

        if (! empty($validated['user_id'])) {
            $linked = User::query()->findOrFail((int) $validated['user_id']);
            if ((int) $linked->company_id !== $companyId) {
                abort(403, 'Linked user belongs to another company.');
            }
        }

        $emp = Employee::create(array_merge($validated, [
            'company_id' => $companyId,
            'house_allowance' => $validated['house_allowance'] ?? '0.00',
            'transport_allowance' => $validated['transport_allowance'] ?? '0.00',
            'status' => 'active',
        ]));

        return back()->with('status', "Created employee {$emp->full_name} ({$emp->employee_code}).");
    }

    public function storeMeta(Request $request): RedirectResponse
    {
        $this->authorize('create', Employee::class);
        $user = $request->user();
        $companyId = $this->resolveCompanyId($user, $request);

        $kind = $request->string('meta_type')->toString();
        if ($kind === 'designation') {
            $v = $request->validate(['title' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:30'], 'department_id' => ['nullable', 'integer', 'exists:departments,id']]);
            Designation::query()->firstOrCreate(['company_id' => $companyId, 'code' => strtoupper($v['code'])], ['title' => $v['title'], 'department_id' => $v['department_id'] ?? null]);

            return back()->with('status', "Saved designation {$v['title']}.");
        }

        if ($kind === 'shift') {
            $v = $request->validate(['name' => ['required', 'string', 'max:80'], 'start_time' => ['required', 'string'], 'end_time' => ['required', 'string'], 'grace_minutes' => ['required', 'integer', 'min:0', 'max:120']]);
            WorkShift::create(array_merge($v, ['company_id' => $companyId]));

            return back()->with('status', "Created work shift {$v['name']}.");
        }

        if ($kind === 'holiday') {
            $v = $request->validate(['title' => ['required', 'string', 'max:140'], 'holiday_date' => ['required', 'date']]);
            Holiday::create(array_merge($v, ['company_id' => $companyId]));

            return back()->with('status', "Added holiday {$v['title']}.");
        }

        return back()->withErrors(['hr' => 'Unsupported HR setup action.']);
    }

    public function markAttendance(Request $request): RedirectResponse
    {
        $this->authorize('create', Employee::class);
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', 'in:present,late,half_day,absent,on_leave'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $employee = Employee::query()->findOrFail((int) $validated['employee_id']);
        $this->authorize('update', $employee);

        Attendance::query()->updateOrCreate(
            ['employee_id' => $employee->id, 'attendance_date' => $validated['attendance_date']],
            [
                'company_id' => $employee->company_id,
                'branch_id' => $employee->branch_id,
                'status' => $validated['status'],
                'notes' => $validated['notes'] ?? null,
                'recorded_by' => $request->user()->id,
            ],
        );

        return back()->with('status', "Attendance marked [{$validated['status']}] for {$employee->full_name}.");
    }

    public function reviewLeave(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $employee = Employee::query()->findOrFail($leaveRequest->employee_id);
        $this->authorize('approveLeave', $employee);

        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'rejection_reason' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            $this->hrService->approveLeave($leaveRequest, $request->user(), $validated['decision'] === 'approve', $validated['rejection_reason'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['hr' => $e->getMessage()]);
        }

        return back()->with('status', "Leave request {$validated['decision']}d.");
    }

    public function storeAdvance(Request $request): RedirectResponse
    {
        $this->authorize('create', Employee::class);
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'monthly_installment' => ['nullable', 'numeric', 'min:0.01'],
            'issued_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $employee = Employee::query()->findOrFail((int) $validated['employee_id']);
        $this->authorize('update', $employee);

        try {
            $adv = $this->hrService->createAdvance($employee, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['hr' => $e->getMessage()]);
        }

        return back()->with('status', "Issued salary advance {$adv->advance_number}.");
    }

    public function generatePayroll(Request $request): RedirectResponse
    {
        $this->authorize('create', Payroll::class);
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'payroll_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'bonus' => ['nullable', 'numeric', 'min:0'],
            'other_deductions' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'in:bank_transfer,cash,bkash,nagad'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $employee = Employee::query()->findOrFail((int) $validated['employee_id']);
        $this->authorize('view', $employee);

        try {
            $prl = $this->hrService->generateMonthlyPayroll($employee, $validated['payroll_month'], $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['hr' => $e->getMessage()]);
        }

        return back()->with('status', "Generated payroll {$prl->payroll_number} (Net: {$prl->net_salary}).");
    }

    public function approvePayroll(Request $request, Payroll $payroll): RedirectResponse
    {
        $this->authorize('approve', $payroll);

        try {
            $updated = $this->hrService->approvePayroll($payroll, $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['hr' => $e->getMessage()]);
        }

        return back()->with('status', "Approved payroll {$updated->payroll_number}.");
    }

    public function payPayroll(Request $request, Payroll $payroll): RedirectResponse
    {
        $this->authorize('pay', $payroll);
        $validated = $request->validate([
            'payment_method' => ['required', 'in:bank_transfer,cash,bkash,nagad'],
            'payment_reference' => ['required', 'string', 'max:120'],
        ]);

        try {
            $updated = $this->hrService->payPayroll($payroll, $request->user(), $validated);
        } catch (\DomainException $e) {
            return back()->withErrors(['hr' => $e->getMessage()]);
        }

        return back()->with('status', "Paid payroll {$updated->payroll_number} and recorded salary expense.");
    }

    public function payslip(Payroll $payroll): View
    {
        $this->authorize('print', $payroll);
        $payroll->load(['company', 'branch', 'employee.designation', 'employee.department', 'expense', 'approver', 'payer']);

        return view('modules.hr.payslip', compact('payroll'));
    }

    public function myAttendance(Request $request): View
    {
        $user = $request->user();
        if ($user->hasAnyRole(['Merchant', 'Customer'])) {
            abort(403, 'Self-service attendance is only for company staff and field agents.');
        }

        $employee = $this->hrService->resolveOrCreateEmployeeForUser($user);
        $todayAtt = Attendance::query()->where('employee_id', $employee->id)->whereDate('attendance_date', now()->toDateString())->first();
        $attendances = Attendance::query()->where('employee_id', $employee->id)->latest('attendance_date')->limit(20)->get();
        $leaves = LeaveRequest::query()->where('employee_id', $employee->id)->latest('id')->limit(15)->get();
        $payrolls = Payroll::query()->where('employee_id', $employee->id)->latest('payroll_month')->get();
        $commissionsMtd = $this->hrService->computeUserMonthlyCommissions($user->id, now()->format('Y-m'));

        return view('modules.hr.my-attendance', compact('employee', 'todayAtt', 'attendances', 'leaves', 'payrolls', 'commissionsMtd'));
    }

    public function checkIn(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasAnyRole(['Merchant', 'Customer'])) {
            abort(403);
        }

        $employee = $this->hrService->resolveOrCreateEmployeeForUser($user);
        try {
            $this->hrService->checkIn($employee, $user, $request->string('notes')->toString() ?: null);
        } catch (\DomainException $e) {
            return back()->withErrors(['hr' => $e->getMessage()]);
        }

        return back()->with('status', 'Checked in successfully for today.');
    }

    public function checkOut(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasAnyRole(['Merchant', 'Customer'])) {
            abort(403);
        }

        $employee = $this->hrService->resolveOrCreateEmployeeForUser($user);
        try {
            $att = $this->hrService->checkOut($employee, $user, $request->string('notes')->toString() ?: null);
        } catch (\DomainException $e) {
            return back()->withErrors(['hr' => $e->getMessage()]);
        }

        return back()->with('status', "Checked out cleanly ({$att->worked_hours} hours logged).");
    }

    public function requestMyLeave(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasAnyRole(['Merchant', 'Customer'])) {
            abort(403);
        }

        $employee = $this->hrService->resolveOrCreateEmployeeForUser($user);
        $validated = $request->validate([
            'leave_type' => ['required', 'in:casual,sick,annual,unpaid,emergency'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $days = \Carbon\Carbon::parse($validated['start_date'])->diffInDays(\Carbon\Carbon::parse($validated['end_date'])) + 1;

        LeaveRequest::create([
            'company_id' => $employee->company_id,
            'employee_id' => $employee->id,
            'leave_type' => $validated['leave_type'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'total_days' => $days,
            'reason' => $validated['reason'],
            'status' => 'pending',
        ]);

        return back()->with('status', "Submitted {$days}-day leave request for HR review.");
    }

    private function resolveCompanyId(User $user, Request $request): int
    {
        if (! $user->isSuperAdmin()) {
            return (int) ($user->company_id ?? -1);
        }

        return (int) ($request->integer('company_id')
            ?: $this->scopeService->activeCompanyId($user)
            ?: Company::query()->value('id'));
    }
}
