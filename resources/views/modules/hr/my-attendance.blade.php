@extends('layouts.app')

@section('title', 'My Attendance & Leave')
@section('page_title', 'My Attendance, Commissions & Leaves')
@section('page_subtitle', $employee->employee_code.' • '.$employee->full_name)

@section('breadcrumbs')
    <li class="breadcrumb-item active">My Attendance</li>
@endsection

@section('content')
    @php $sym = config('erp.currency_symbol', '৳'); @endphp

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">Today Status</div><div class="kpi-value mt-1 fs-5">{{ $todayAtt ? ucfirst($todayAtt->status) : 'Not Checked In' }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">MTD Delivery Comm.</div><div class="kpi-value mt-1 text-success">{{ $sym }} {{ number_format((float) $commissionsMtd['delivery_commission'], 2) }}</div></div></div>
        <div class="col-6 col-md-3"><div class="kpi-card"><div class="kpi-label">MTD Pickup Comm.</div><div class="kpi-value mt-1 text-primary">{{ $sym }} {{ number_format((float) $commissionsMtd['pickup_commission'], 2) }}</div></div></div>
        <div class="col-6 col-md-3">
            <div class="kpi-card d-flex align-items-center justify-content-between">
                @if (! $todayAtt || ! $todayAtt->check_in_at)
                    <form method="POST" action="{{ route('hr.my-attendance.check-in') }}" class="w-100">
                        @csrf <button type="submit" class="btn btn-success w-100">Check In Now</button>
                    </form>
                @elseif (! $todayAtt->check_out_at)
                    <form method="POST" action="{{ route('hr.my-attendance.check-out') }}" class="w-100">
                        @csrf <button type="submit" class="btn btn-warning w-100">Check Out Now</button>
                    </form>
                @else
                    <div class="small fw-semibold text-success">Completed ({{ $todayAtt->worked_hours }} hrs)</div>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="erp-card overflow-hidden mb-4">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">Recent Attendance History</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 small">
                        <thead class="table-light"><tr><th>Date</th><th>In</th><th>Out</th><th>Hours</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($attendances as $a)
                                <tr>
                                    <td>{{ $a->attendance_date->format('d M Y') }}</td>
                                    <td>{{ optional($a->check_in_at)->format('h:i A') ?? '—' }}</td>
                                    <td>{{ optional($a->check_out_at)->format('h:i A') ?? '—' }}</td>
                                    <td>{{ $a->worked_hours }}</td>
                                    <td><span class="badge text-bg-secondary">{{ ucfirst($a->status) }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center py-3 text-muted">No attendance records yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom"><h6 class="fw-bold mb-0">My Payslips</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 small">
                        <thead class="table-light"><tr><th>Month</th><th>Net Salary</th><th>Status</th><th class="text-end">Payslip</th></tr></thead>
                        <tbody>
                            @forelse ($payrolls as $p)
                                <tr>
                                    <td>{{ $p->payroll_month }}</td>
                                    <td class="fw-semibold">{{ $sym }} {{ number_format((float) $p->net_salary, 2) }}</td>
                                    <td><span class="badge text-bg-light border">{{ ucfirst($p->status) }}</span></td>
                                    <td class="text-end"><a href="{{ route('hr.payrolls.payslip', $p) }}" target="_blank" class="btn btn-sm btn-outline-primary py-0 px-2">View</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-3 text-muted">No payslips yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="erp-card p-4">
                <h6 class="fw-bold mb-3">Request Leave</h6>
                <form method="POST" action="{{ route('hr.my-attendance.leave') }}" class="row g-2 mb-4 pb-3 border-bottom">
                    @csrf
                    <div class="col-4">
                        <label class="form-label small fw-semibold mb-1">Type</label>
                        <select name="leave_type" class="form-select form-select-sm" required>
                            <option value="casual">Casual</option>
                            <option value="sick">Sick</option>
                            <option value="annual">Annual</option>
                            <option value="emergency">Emergency</option>
                            <option value="unpaid">Unpaid</option>
                        </select>
                    </div>
                    <div class="col-4"><label class="form-label small fw-semibold mb-1">From</label><input type="date" name="start_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                    <div class="col-4"><label class="form-label small fw-semibold mb-1">To</label><input type="date" name="end_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                    <div class="col-12"><input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason for leave" required></div>
                    <div class="col-12"><button type="submit" class="btn btn-sm btn-primary">Submit Leave Request</button></div>
                </form>

                @forelse ($leaves as $lv)
                    <div class="border rounded p-2 mb-2 small d-flex justify-content-between">
                        <div><strong>{{ ucfirst($lv->leave_type) }} ({{ $lv->total_days }}d)</strong> &bull; {{ $lv->start_date->format('d M') }} &ndash; {{ $lv->end_date->format('d M') }}<div class="text-muted">{{ $lv->reason }}</div></div>
                        <span class="badge {{ $lv->status === 'approved' ? 'text-bg-success' : ($lv->status === 'rejected' ? 'text-bg-danger' : 'text-bg-warning') }} align-self-center">{{ ucfirst($lv->status) }}</span>
                    </div>
                @empty
                    <p class="small text-muted mb-0">No leave requests submitted.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
