@extends('layouts.app')

@section('title', 'Notifications')
@section('page_title', 'Notification Inbox & Dispatch Logs')
@section('page_subtitle', 'Track in-app alerts, SMS/WhatsApp dispatches, and email notifications.')

@section('breadcrumbs')
    <li class="breadcrumb-item active">Notifications</li>
@endsection

@section('content')
    <div class="erp-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Channel</th>
                        <th>Event</th>
                        <th>Parcel</th>
                        <th>Subject / Message</th>
                        <th>Recipient</th>
                        <th>Status</th>
                        <th>Time</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr class="{{ (! $log->read_at && $log->channel === 'database') ? 'table-primary bg-opacity-10' : '' }}">
                            <td><span class="badge text-bg-light border">{{ strtoupper($log->channel) }}</span></td>
                            <td class="font-monospace">{{ $log->event_key }}</td>
                            <td>
                                @if ($log->parcel)
                                    <a href="{{ route('parcels.show', $log->parcel) }}" class="font-monospace text-decoration-none">{{ $log->parcel->tracking_number }}</a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if ($log->subject)
                                    <div class="fw-semibold">{{ $log->subject }}</div>
                                @endif
                                <div class="text-muted text-break">{{ $log->message }}</div>
                            </td>
                            <td class="font-monospace">{{ $log->recipient }}</td>
                            <td>
                                @php($badge = match ($log->status) { 'sent' => 'text-bg-success', 'failed' => 'text-bg-danger', default => 'text-bg-secondary' })
                                <span class="badge {{ $badge }}">{{ ucfirst($log->status) }}</span>
                                @if ($log->channel === 'database')
                                    <span class="badge {{ $log->read_at ? 'text-bg-light border text-muted' : 'text-bg-warning' }}">
                                        {{ $log->read_at ? 'Read' : 'Unread' }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-muted">{{ ($log->sent_at ?? $log->created_at)?->format('d M Y, h:i A') }}</td>
                            <td class="text-end">
                                @if (! $log->read_at && (int) $log->user_id === (int) auth()->id())
                                    <form method="POST" action="{{ route('notifications.read', $log) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-primary">Mark Read</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center py-4 text-muted">No notifications recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())
            <div class="p-3 border-top">{{ $logs->links() }}</div>
        @endif
    </div>
@endsection
