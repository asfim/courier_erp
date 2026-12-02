@extends('layouts.app')

@section('title', 'HR & Payroll Management')
@section('page_title', 'Human Resources, Attendance & Payroll')
@section('page_subtitle', 'Manage employees, shifts, daily attendance, leaves, salary advances, rider commissions, and payroll disbursement.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">HR &amp; Payroll</li>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Active Employees</div><div class="kpi-value mt-1">{{ $employees->where('status', 'active')->count() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Present Today</div><div class="kpi-value mt-1 text-success">{{ $todayAttendances->whereIn('status', ['present', 'late'])->count() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Pending Leaves</div><div class="kpi-value mt-1 text-warning">{{ $leaves->where('status', 'pending')->count() }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Payrolls Processed</div><div class="kpi-value mt-1 text-primary">{{ $payrolls->count() }}</div></div></div>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabEmp" type="button">Employees ({{ $employees->count() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAtt" type="button">Attendance &amp; Leaves</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPayroll" type="button">Advances &amp; Payroll ({{ $payrolls->count() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabSetup" type="button">Designations / Shifts / Holidays</button></li>
    </ul>

    <div class="tab-content">
        {{-- Tab 1: Employees --}}
        <div class="tab-pane fade show active" id="tabEmp">
            @can('create', \App\Modules\HR\Models\Employee::class)
                <div class="erp-card p-4 mb-4">
                    <h6 class="fw-bold mb-3">Onboard Employee Profile</h6>
                    <form method="POST" action="{{ route('hr.employees.store') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Code *</label><input type="text" name="employee_code" class="form-control form-control-sm" placeholder="EMP-101" required></div>
                        <div class="col-6 col-md-3"><label class="form-label small fw-semibold mb-1">Full Name *</label><input type="text" name="full_name" class="form-control form-control-sm" required></div>
                        <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Phone *</label><input type="text" name="phone" class="form-control form-control-sm" required></div>
                        <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Joining Date *</label><input type="date" name="joining_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-1">Link System User</label>
                            <select name="user_id" class="form-select form-select-sm">
                                <option value="">None / Offline Staff</option>
                                @foreach ($unlinkedStaff as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Branch</label>
                            <select name="branch_id" class="form-select form-select-sm">
                                <option value="">Head Office</option>
                                @foreach ($branches as $br)<option value="{{ $br->id }}">{{ $br->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Type</label>
                            <select name="employment_type" class="form-select form-select-sm" required>
                                <option value="full_time">Full Time</option>
                                <option value="commission">Commission Rider</option>
                                <option value="contract">Contract</option>
                                <option value="part_time">Part Time</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Basic Salary *</label><input type="number" step="0.01" min="0" name="basic_salary" value="15000" class="form-control form-control-sm" required></div>
                        <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">House Allow.</label><input type="number" step="0.01" min="0" name="house_allowance" value="0" class="form-control form-control-sm"></div>
                        <div class="col-6 col-md-2"><label class="form-label small fw-semibold mb-1">Transport</label><input type="number" step="0.01" min="0" name="transport_allowance" value="0" class="form-control form-control-sm"></div>
                        <div class="col-6 col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100">Add Employee</button></div>
                    </form>
                </div>
            @endcan

            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light"><tr><th>Code</th><th>Name</th><th>Branch / Dept</th><th>Type</th><th class="text-end">Basic Salary</th><th class="text-end">Allowances</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($employees as $emp)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $emp->employee_code }}</td>
                                    <td><div class="fw-semibold">{{ $emp->full_name }}</div><div class="text-muted">{{ $emp->phone }}</div></td>
                                    <td>{{ $emp->branch?->name ?? 'HQ' }} <div class="text-muted">{{ $emp->designation?->title ?? $emp->department?->name }}</div></td>
                                    <td class="text-capitalize">{{ str_replace('_', ' ', $emp->employment_type) }}</td>
                                    <td class="text-end fw-semibold">{{ $sym }} {{ number_format((float) $emp->basic_salary, 2) }}</td>
                                    <td class="text-end">{{ $sym }} {{ number_format((float) $emp->house_allowance + (float) $emp->transport_allowance, 2) }}</td>
                                    <td><span class="badge text-bg-success">{{ ucfirst($emp->status) }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center py-4 text-muted">No employees onboarded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Tab 2: Attendance & Leaves --}}
        <div class="tab-pane fade" id="tabAtt">
            <div class="row g-4">
                <div class="col-lg-5">
                    @can('create', \App\Modules\HR\Models\Employee::class)
                        <div class="erp-card p-4 mb-3">
                            <h6 class="fw-bold mb-3">Record Daily Attendance</h6>
                            <form method="POST" action="{{ route('hr.attendance.mark') }}" class="row g-2">
                                @csrf
                                <div class="col-12">
                                    <select name="employee_id" class="form-select form-select-sm" required>
                                        @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->employee_code }} - {{ $e->full_name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-6"><input type="date" name="attendance_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                                <div class="col-6">
                                    <select name="status" class="form-select form-select-sm">
                                        <option value="present">Present</option>
                                        <option value="late">Late</option>
                                        <option value="half_day">Half Day</option>
                                        <option value="absent">Absent</option>
                                        <option value="on_leave">On Leave</option>
                                    </select>
                                </div>
                                <div class="col-12"><button type="submit" class="btn btn-sm btn-primary w-100">Mark Attendance</button></div>
                            </form>
                        </div>
                    @endcan

                    <div class="erp-card p-4">
                        <h6 class="fw-bold mb-2">Today's Log ({{ $todayAttendances->count() }})</h6>
                        @forelse ($todayAttendances as $att)
                            <div class="border-bottom py-1 small d-flex justify-content-between">
                                <span>{{ $att->employee?->full_name }}</span>
                                <span class="badge text-bg-secondary">{{ ucfirst($att->status) }} ({{ $att->worked_hours }}h)</span>
                            </div>
                        @empty
                            <p class="small text-muted mb-0">No check-ins recorded today.</p>
                        @endforelse
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="erp-card overflow-hidden">
                        <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Leave Requests</h6></div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small align-middle">
                                <thead class="table-light"><tr><th>Employee</th><th>Type &amp; Dates</th><th>Days</th><th>Status</th><th class="text-end">Review</th></tr></thead>
                                <tbody>
                                    @forelse ($leaves as $lv)
                                        <tr>
                                            <td class="fw-semibold">{{ $lv->employee?->full_name }}</td>
                                            <td>{{ ucfirst($lv->leave_type) }}<div class="text-muted">{{ $lv->start_date->format('d M') }} &ndash; {{ $lv->end_date->format('d M') }}</div></td>
                                            <td>{{ $lv->total_days }}</td>
                                            <td><span class="badge {{ $lv->status === 'approved' ? 'text-bg-success' : ($lv->status === 'rejected' ? 'text-bg-danger' : 'text-bg-warning') }}">{{ ucfirst($lv->status) }}</span></td>
                                            <td class="text-end">
                                                @if ($lv->status === 'pending')
                                                    @can('approveLeave', $lv->employee)
                                                        <form method="POST" action="{{ route('hr.leaves.review', $lv) }}" class="d-inline">
                                                            @csrf <input type="hidden" name="decision" value="approve">
                                                            <button type="submit" class="btn btn-sm btn-success py-0 px-2">Approve</button>
                                                        </form>
                                                        <form method="POST" action="{{ route('hr.leaves.review', $lv) }}" class="d-inline">
                                                            @csrf <input type="hidden" name="decision" value="reject">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">Reject</button>
                                                        </form>
                                                    @endcan
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center py-3 text-muted">No leave requests found.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tab 3: Advances & Payroll --}}
        <div class="tab-pane fade" id="tabPayroll">
            <div class="row g-4 mb-4">
                <div class="col-lg-5">
                    @can('create', \App\Modules\HR\Models\Employee::class)
                        <div class="erp-card p-4">
                            <h6 class="fw-bold mb-3">Issue Salary Advance / Loan</h6>
                            <form method="POST" action="{{ route('hr.advances.store') }}" class="row g-2">
                                @csrf
                                <div class="col-12">
                                    <select name="employee_id" class="form-select form-select-sm" required>
                                        @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->employee_code }} - {{ $e->full_name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-4"><label class="form-label small fw-semibold mb-1">Amount *</label><input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm" required></div>
                                <div class="col-4"><label class="form-label small fw-semibold mb-1">Installment</label><input type="number" step="0.01" min="1" name="monthly_installment" class="form-control form-control-sm"></div>
                                <div class="col-4"><label class="form-label small fw-semibold mb-1">Date *</label><input type="date" name="issued_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                                <div class="col-12"><input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason"></div>
                                <div class="col-12"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Issue Advance</button></div>
                            </form>
                        </div>
                    @endcan
                </div>
                <div class="col-lg-7">
                    @can('create', \App\Modules\HR\Models\Payroll::class)
                        <div class="erp-card p-4">
                            <h6 class="fw-bold mb-3">Generate Monthly Payroll (Auto-Includes Rider &amp; Pickup Commissions)</h6>
                            <form method="POST" action="{{ route('hr.payrolls.store') }}" class="row g-2 align-items-end">
                                @csrf
                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold mb-1">Employee *</label>
                                    <select name="employee_id" class="form-select form-select-sm" required>
                                        @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->employee_code }} - {{ $e->full_name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Month *</label><input type="month" name="payroll_month" value="{{ now()->format('Y-m') }}" class="form-control form-control-sm" required></div>
                                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Bonus</label><input type="number" step="0.01" min="0" name="bonus" value="0" class="form-control form-control-sm"></div>
                                <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100">Generate</button></div>
                            </form>
                        </div>
                    @endcan
                </div>
            </div>

            <div class="erp-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light"><tr><th>Payroll #</th><th>Employee</th><th>Month</th><th class="text-end">Basic + Allow</th><th class="text-end">Commissions</th><th class="text-end">Advance Ded.</th><th class="text-end">Net Salary</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            @forelse ($payrolls as $prl)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $prl->payroll_number }}</td>
                                    <td>{{ $prl->employee?->full_name }}</td>
                                    <td>{{ $prl->payroll_month }}</td>
                                    <td class="text-end">{{ $sym }} {{ number_format((float) $prl->basic_salary + (float) $prl->allowances, 2) }}</td>
                                    <td class="text-end text-success">{{ $sym }} {{ number_format((float) $prl->delivery_commission + (float) $prl->pickup_commission, 2) }}</td>
                                    <td class="text-end text-danger">-{{ $sym }} {{ number_format((float) $prl->advance_deduction, 2) }}</td>
                                    <td class="text-end fw-bold">{{ $sym }} {{ number_format((float) $prl->net_salary, 2) }}</td>
                                    <td><span class="badge {{ $prl->status === 'paid' ? 'text-bg-success' : ($prl->status === 'approved' ? 'text-bg-primary' : 'text-bg-warning') }}">{{ ucfirst($prl->status) }}</span></td>
                                    <td class="text-end">
                                        @if ($prl->status === 'draft')
                                            @can('approve', $prl)
                                                <form method="POST" action="{{ route('hr.payrolls.approve', $prl) }}" class="d-inline">
                                                    @csrf <button type="submit" class="btn btn-sm btn-outline-success py-0 px-2">Approve</button>
                                                </form>
                                            @endcan
                                        @elseif ($prl->status === 'approved')
                                            @can('pay', $prl)
                                                <form method="POST" action="{{ route('hr.payrolls.pay', $prl) }}" class="d-inline">
                                                    @csrf
                                                    <input type="hidden" name="payment_method" value="bank_transfer">
                                                    <input type="hidden" name="payment_reference" value="SAL-{{ $prl->payroll_number }}">
                                                    <button type="submit" class="btn btn-sm btn-primary py-0 px-2">Disburse Salary</button>
                                                </form>
                                            @endcan
                                        @endif
                                        @can('print', $prl)
                                            <a href="{{ route('hr.payrolls.payslip', $prl) }}" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2">Payslip</a>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center py-4 text-muted">No payroll records generated yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Tab 4: Setup --}}
        <div class="tab-pane fade" id="tabSetup">
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="erp-card p-3">
                        <h6 class="fw-bold mb-2">Designations ({{ $designations->count() }})</h6>
                        @can('create', \App\Modules\HR\Models\Employee::class)
                            <form method="POST" action="{{ route('hr.meta.store') }}" class="row g-2 mb-3">
                                @csrf <input type="hidden" name="meta_type" value="designation">
                                <div class="col-5"><input type="text" name="code" class="form-control form-control-sm" placeholder="DSG-01" required></div>
                                <div class="col-7"><input type="text" name="title" class="form-control form-control-sm" placeholder="Senior Rider" required></div>
                                <div class="col-12"><button type="submit" class="btn btn-sm btn-primary w-100">Add Designation</button></div>
                            </form>
                        @endcan
                        @foreach ($designations as $d)<div class="small border-bottom py-1">{{ $d->code }} &bull; {{ $d->title }}</div>@endforeach
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="erp-card p-3">
                        <h6 class="fw-bold mb-2">Work Shifts ({{ $shifts->count() }})</h6>
                        @can('create', \App\Modules\HR\Models\Employee::class)
                            <form method="POST" action="{{ route('hr.meta.store') }}" class="row g-2 mb-3">
                                @csrf <input type="hidden" name="meta_type" value="shift">
                                <div class="col-12"><input type="text" name="name" class="form-control form-control-sm" placeholder="Morning Shift" required></div>
                                <div class="col-4"><input type="time" name="start_time" value="09:00" class="form-control form-control-sm" required></div>
                                <div class="col-4"><input type="time" name="end_time" value="18:00" class="form-control form-control-sm" required></div>
                                <div class="col-4"><input type="number" name="grace_minutes" value="15" class="form-control form-control-sm" required></div>
                                <div class="col-12"><button type="submit" class="btn btn-sm btn-primary w-100">Add Shift</button></div>
                            </form>
                        @endcan
                        @foreach ($shifts as $s)<div class="small border-bottom py-1">{{ $s->name }} ({{ $s->start_time }} - {{ $s->end_time }})</div>@endforeach
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="erp-card p-3">
                        <h6 class="fw-bold mb-2">Holidays ({{ $holidays->count() }})</h6>
                        @can('create', \App\Modules\HR\Models\Employee::class)
                            <form method="POST" action="{{ route('hr.meta.store') }}" class="row g-2 mb-3">
                                @csrf <input type="hidden" name="meta_type" value="holiday">
                                <div class="col-6"><input type="text" name="title" class="form-control form-control-sm" placeholder="Victory Day" required></div>
                                <div class="col-6"><input type="date" name="holiday_date" class="form-control form-control-sm" required></div>
                                <div class="col-12"><button type="submit" class="btn btn-sm btn-primary w-100">Add Holiday</button></div>
                            </form>
                        @endcan
                        @foreach ($holidays as $h)<div class="small border-bottom py-1">{{ $h->holiday_date->format('d M Y') }} &bull; {{ $h->title }}</div>@endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
