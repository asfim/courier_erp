<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function __construct(
        private readonly SupportTicketService $ticketService,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', SupportTicket::class);
        $user = $request->user();

        $status = $request->string('status')->toString();
        $base = SupportTicket::query()->accessibleBy($user);

        $tickets = (clone $base)
            ->with(['parcel:id,tracking_number', 'creator:id,name', 'assignee:id,name', 'merchant:id,business_name'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'open' => (clone $base)->whereIn('status', ['open', 'in_progress'])->count(),
            'resolved' => (clone $base)->whereIn('status', ['resolved', 'closed'])->count(),
            'breached' => (clone $base)->whereNotIn('status', ['resolved', 'closed'])->where('sla_due_at', '<', now())->count(),
        ];

        return view('modules.support.index', compact('tickets', 'stats', 'status'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', SupportTicket::class);
        $parcels = Parcel::query()->accessibleBy($request->user())->latest('id')->limit(60)->get(['id', 'tracking_number', 'current_status']);

        return view('modules.support.create', compact('parcels'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', SupportTicket::class);
        $user = $request->user();

        $validated = $request->validate([
            'parcel_id' => ['nullable', 'integer', 'exists:parcels,id'],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['required', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'subject' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:3000'],
        ]);

        if (! empty($validated['parcel_id'])) {
            $parcel = Parcel::query()->findOrFail((int) $validated['parcel_id']);
            $this->authorize('view', $parcel);
        }

        $ticket = $this->ticketService->createTicket($user, $validated);

        return redirect()
            ->route('support.show', $ticket)
            ->with('status', "Created support ticket {$ticket->ticket_number} (SLA due: {$ticket->sla_due_at->format('d M Y, h:i A')}).");
    }

    public function show(Request $request, SupportTicket $supportTicket): View
    {
        $this->authorize('view', $supportTicket);
        $user = $request->user();

        $supportTicket->load(['parcel', 'merchant', 'customer', 'creator', 'assignee', 'replies.author']);
        $canSeeInternal = $user->can('support.edit') || $user->can('support.assign');

        $visibleReplies = $canSeeInternal
            ? $supportTicket->replies
            : $supportTicket->replies->where('is_internal_note', false);

        $agents = $canSeeInternal
            ? User::query()->where('company_id', $supportTicket->company_id)->where('user_type', 'staff')->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('modules.support.show', compact('supportTicket', 'visibleReplies', 'canSeeInternal', 'agents'));
    }

    public function reply(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        $this->authorize('reply', $supportTicket);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:3000'],
            'is_internal_note' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in(array_keys(SupportTicket::STATUSES))],
        ]);

        $isInternal = $request->boolean('is_internal_note');
        if ($isInternal && ! ($request->user()->can('support.edit') || $request->user()->can('support.assign'))) {
            abort(403, 'Only support staff may post internal notes.');
        }

        try {
            $this->ticketService->addReply(
                $supportTicket,
                $request->user(),
                $validated['message'],
                $isInternal,
                $validated['status'] ?? null,
            );
        } catch (\DomainException $e) {
            return back()->withErrors(['support' => $e->getMessage()]);
        }

        return back()->with('status', 'Reply added to ticket.');
    }

    public function assign(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        $this->authorize('manage', $supportTicket);

        $validated = $request->validate([
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['required', Rule::in(array_keys(SupportTicket::STATUSES))],
        ]);

        if (! empty($validated['assigned_to'])) {
            $agent = User::query()->findOrFail((int) $validated['assigned_to']);
            if (! $request->user()->isSuperAdmin() && (int) $agent->company_id !== (int) $supportTicket->company_id) {
                abort(403, 'Support assignee must belong to the same company.');
            }
        }

        $updates = [
            'assigned_to' => $validated['assigned_to'] ?? null,
            'status' => $validated['status'],
        ];
        if (in_array($validated['status'], ['resolved', 'closed'], true) && ! $supportTicket->resolved_at) {
            $updates['resolved_at'] = now();
        }

        $supportTicket->update($updates);

        return back()->with('status', "Updated ticket {$supportTicket->ticket_number} assignment/status.");
    }
}
