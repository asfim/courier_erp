@extends('layouts.app')

@section('title', $branch->name)
@section('page_title', $branch->name)
@section('page_subtitle', ($branch->company?->name ?? '').' • Code: '.$branch->code.' • '.(\App\Modules\Organization\Models\Branch::TYPES[$branch->branch_type] ?? $branch->branch_type))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('branches.index') }}">Branches</a></li>
    <li class="breadcrumb-item active">{{ $branch->code }}</li>
@endsection

@section('page_actions')
    @can('update', $branch)
        <a href="{{ route('branches.edit', $branch) }}" class="btn btn-sm btn-primary">Edit Branch</a>
    @endcan
    @can('delete', $branch)
        <form action="{{ route('branches.destroy', $branch) }}" method="POST" class="d-inline">
            @csrf
            @method('DELETE')
            <button type="button" class="btn btn-sm btn-outline-danger" data-confirm="Archive branch {{ $branch->name }}?">Archive</button>
        </form>
    @endcan
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Branch Details</h6>
                <dl class="row small mb-0">
                    <dt class="col-4 text-muted">Status</dt>
                    <dd class="col-8"><span class="badge {{ $branch->operating_status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst(str_replace('_', ' ', $branch->operating_status)) }}</span></dd>
                    <dt class="col-4 text-muted">Manager</dt>
                    <dd class="col-8">{{ $branch->manager?->name ?? 'Unassigned' }}</dd>
                    <dt class="col-4 text-muted">Contact</dt>
                    <dd class="col-8">{{ $branch->phone ?? '—' }}<br>{{ $branch->email ?? '' }}</dd>
                    <dt class="col-4 text-muted">Location</dt>
                    <dd class="col-8">{{ trim(collect([$branch->area, $branch->upazila, $branch->district, $branch->division])->filter()->implode(', ')) ?: '—' }}</dd>
                    <dt class="col-4 text-muted">Opening Date</dt>
                    <dd class="col-8">{{ $branch->opening_date?->format('d M Y') ?? '—' }}</dd>
                    <dt class="col-4 text-muted">Address</dt>
                    <dd class="col-8 mb-0">{{ $branch->address ?? '—' }}</dd>
                </dl>
            </div>

            @can('assignStaff', $branch)
                <div class="erp-card p-4">
                    <h6 class="fw-bold mb-3">Assign User / Staff to Branch</h6>
                    <form action="{{ route('branches.assign-users', $branch) }}" method="POST" data-loading>
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Staff Member</label>
                            <select name="user_id" class="form-select form-select-sm" required>
                                <option value="">Select user...</option>
                                @foreach ($candidateUsers as $candidate)
                                    <option value="{{ $candidate->id }}">{{ $candidate->name }} ({{ $candidate->email }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="is_primary" id="assignPrimary" value="1">
                            <label class="form-check-label small" for="assignPrimary">Set as user's primary branch</label>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="can_access_financials" id="assignFin" value="1">
                            <label class="form-check-label small" for="assignFin">Allow viewing branch financial data</label>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">Assign to Branch</button>
                    </form>
                </div>
            @endcan
        </div>

        <div class="col-lg-7">
            <div class="erp-card overflow-hidden">
                <div class="p-3 border-bottom">
                    <h6 class="fw-bold mb-0">Authorized Branch Users ({{ $assignedUsers->count() }})</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm mb-0">
                        <thead><tr><th>Name</th><th>Role</th><th>Primary</th><th>Financials</th></tr></thead>
                        <tbody>
                        @forelse ($assignedUsers as $staff)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $staff->name }}</div>
                                    <div class="small text-muted">{{ $staff->email }}</div>
                                </td>
                                <td><span class="badge text-bg-light border text-dark">{{ $staff->primaryRoleName() }}</span></td>
                                <td>{!! $staff->pivot->is_primary ? '<span class="badge text-bg-primary">Primary</span>' : '<span class="text-muted small">Secondary</span>' !!}</td>
                                <td>{!! $staff->pivot->can_access_financials ? '<span class="badge text-bg-success">Allowed</span>' : '<span class="badge text-bg-secondary">Restricted</span>' !!}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">No explicitly assigned branch users yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
