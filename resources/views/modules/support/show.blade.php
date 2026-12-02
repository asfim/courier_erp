@extends('layouts.app')

@section('title', $supportTicket->ticket_number)
@section('page_title', 'Ticket ' . $supportTicket->ticket_number)
@section('page_subtitle', $supportTicket->subject)

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('support.index') }}">Support Helpdesk</a></li>
    <li class="breadcrumb-item active">{{ $supportTicket->ticket_number }}</li>
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="erp-card p-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-1">{{ $supportTicket->subject }}</h5>
                        <div class="small text-muted">
                            Opened by <strong>{{ $supportTicket->creator?->name }}</strong>
                            on {{ $supportTicket->created_at?->format('d M Y, h:i A') }}
                        </div>
                    </div>
                    <div class="d-flex gap-1">
                        <span class="badge text-bg-info">{{ ucfirst($supportTicket->priority) }}</span>
                        <span class="badge text-bg-light border">{{ \App\Modules\Support\Models\SupportTicket::STATUSES[$supportTicket->status] ?? $supportTicket->status }}</span>
                    </div>
                </div>
                <p class="mb-0 small" style="white-space: pre-line;">{{ $supportTicket->description }}</p>
            </div>

            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Conversation Thread ({{ $visibleReplies->count() }})</h6>
                <div class="d-flex flex-column gap-3">
                    @forelse ($visibleReplies as $reply)
                        <div class="border rounded p-3 {{ $reply->is_internal_note ? 'border-warning bg-warning-subtle' : 'bg-light' }}">
                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                <div>
                                    <strong>{{ $reply->author?->name ?? 'System' }}</strong>
                                    @if ($reply->is_internal_note)
                                        <span class="badge text-bg-warning ms-1">Internal Note (Staff Only)</span>
                                    @endif
                                </div>
                                <span class="text-muted">{{ $reply->created_at?->format('d M Y, h:i A') }}</span>
                            </div>
                            <div class="small" style="white-space: pre-line;">{{ $reply->message }}</div>
                        </div>
                    @empty
                        <div class="text-muted small">No replies yet.</div>
                    @endforelse
                </div>
            </div>

            @can('reply', $supportTicket)
                <div class="erp-card p-4">
                    <h6 class="fw-bold mb-3">Post Reply</h6>
                    <form method="POST" action="{{ route('support.reply', $supportTicket) }}" class="row g-3">
                        @csrf
                        <div class="col-12">
                            <textarea name="message" rows="3" class="form-control form-control-sm" placeholder="Write your response..." required></textarea>
                        </div>
                        @if ($canSeeInternal)
                            <div class="col-md-6 d-flex align-items-center">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_internal_note" value="1" id="internalNoteChk">
                                    <label class="form-check-label small fw-semibold" for="internalNoteChk">Internal Note (hidden from Merchant &amp; Customer)</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <select name="status" class="form-select form-select-sm">
                                    <option value="">Keep current status</option>
                                    @foreach (\App\Modules\Support\Models\SupportTicket::STATUSES as $k => $lbl)
                                        <option value="{{ $k }}">{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-12">
                            <button type="submit" class="btn btn-sm btn-primary">Send Reply</button>
                        </div>
                    </form>
                </div>
            @endcan
        </div>

        <div class="col-lg-4">
            <div class="erp-card p-4 mb-4">
                <h6 class="fw-bold mb-3">Ticket Metadata &amp; SLA</h6>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted">Category</dt>
                    <dd class="col-7">{{ \App\Modules\Support\Models\SupportTicket::CATEGORIES[$supportTicket->category] ?? $supportTicket->category }}</dd>

                    <dt class="col-5 text-muted">SLA Due</dt>
                    <dd class="col-7">
                        {{ $supportTicket->sla_due_at?->format('d M Y, h:i A') }}
                        @if (! in_array($supportTicket->status, ['resolved', 'closed'], true) && $supportTicket->sla_due_at?->isPast())
                            <span class="badge text-bg-danger d-inline-block mt-1">Breached</span>
                        @endif
                    </dd>

                    <dt class="col-5 text-muted">First Response</dt>
                    <dd class="col-7">{{ $supportTicket->first_responded_at?->format('d M Y, h:i A') ?? 'Pending' }}</dd>

                    <dt class="col-5 text-muted">Resolved At</dt>
                    <dd class="col-7">{{ $supportTicket->resolved_at?->format('d M Y, h:i A') ?? '—' }}</dd>

                    <dt class="col-5 text-muted">Parcel</dt>
                    <dd class="col-7">
                        @if ($supportTicket->parcel)
                            <a href="{{ route('parcels.show', $supportTicket->parcel) }}" class="font-monospace">{{ $supportTicket->parcel->tracking_number }}</a>
                        @else
                            —
                        @endif
                    </dd>

                    <dt class="col-5 text-muted">Merchant</dt>
                    <dd class="col-7">{{ $supportTicket->merchant?->business_name ?? '—' }}</dd>

                    <dt class="col-5 text-muted">Assigned To</dt>
                    <dd class="col-7">{{ $supportTicket->assignee?->name ?? 'Unassigned' }}</dd>
                </dl>
            </div>

            @can('manage', $supportTicket)
                <div class="erp-card p-4">
                    <h6 class="fw-bold mb-3">Assignment &amp; Status</h6>
                    <form method="POST" action="{{ route('support.assign', $supportTicket) }}" class="row g-2">
                        @csrf
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Assign Agent</label>
                            <select name="assigned_to" class="form-select form-select-sm">
                                <option value="">Unassigned</option>
                                @foreach ($agents as $agent)
                                    <option value="{{ $agent->id }}" @selected((int) $supportTicket->assigned_to === (int) $agent->id)>{{ $agent->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Ticket Status</label>
                            <select name="status" class="form-select form-select-sm" required>
                                @foreach (\App\Modules\Support\Models\SupportTicket::STATUSES as $k => $lbl)
                                    <option value="{{ $k }}" @selected($supportTicket->status === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 mt-2">
                            <button type="submit" class="btn btn-sm btn-primary w-100">Save Assignment</button>
                        </div>
                    </form>
                </div>
            @endcan
        </div>
    </div>
@endsection
