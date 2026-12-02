<?php

namespace App\Modules\Support\Services;

use App\Models\User;
use App\Modules\Identity\Services\AuditLogger;
use App\Modules\Parcel\Models\Parcel;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Models\SupportTicketReply;
use Illuminate\Support\Facades\DB;

class SupportTicketService
{
    public const SLA_HOURS = [
        'urgent' => 4,
        'high' => 12,
        'medium' => 24,
        'low' => 48,
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTicket(User $creator, array $data): SupportTicket
    {
        return DB::transaction(function () use ($creator, $data): SupportTicket {
            $parcel = ! empty($data['parcel_id']) ? Parcel::query()->find((int) $data['parcel_id']) : null;
            $companyId = $parcel?->company_id ?? (int) ($data['company_id'] ?? $creator->company_id);

            $priority = (string) ($data['priority'] ?? 'medium');
            $slaHours = self::SLA_HOURS[$priority] ?? 24;

            $prefix = 'TKT-'.now()->format('Ymd');
            $seq = (int) SupportTicket::query()->where('ticket_number', 'like', $prefix.'-%')->count() + 1;
            $tktNo = sprintf('%s-%06d', $prefix, $seq);
            while (SupportTicket::query()->where('ticket_number', $tktNo)->exists()) {
                $seq++;
                $tktNo = sprintf('%s-%06d', $prefix, $seq);
            }

            $ticket = SupportTicket::create([
                'company_id' => $companyId,
                'branch_id' => $parcel?->current_branch_id ?? $parcel?->origin_branch_id ?? $creator->primary_branch_id,
                'merchant_id' => $parcel?->merchant_id ?? ($creator->hasRole('Merchant') ? $creator->merchant?->id : ($data['merchant_id'] ?? null)),
                'customer_id' => $parcel?->customer_id ?? ($creator->hasRole('Customer') ? $creator->customer?->id : ($data['customer_id'] ?? null)),
                'parcel_id' => $parcel?->id,
                'created_by' => $creator->id,
                'ticket_number' => $tktNo,
                'category' => $data['category'],
                'priority' => $priority,
                'subject' => $data['subject'],
                'description' => $data['description'],
                'status' => 'open',
                'sla_due_at' => now()->addHours($slaHours),
            ]);

            AuditLogger::log('support_ticket_created', 'support', $ticket, null, ['priority' => $priority], "Opened support ticket {$tktNo}", $creator->id);

            return $ticket;
        });
    }

    public function addReply(SupportTicket $ticket, User $author, string $message, bool $internalNote = false, ?string $newStatus = null): SupportTicketReply
    {
        return DB::transaction(function () use ($ticket, $author, $message, $internalNote, $newStatus): SupportTicketReply {
            /** @var SupportTicket $locked */
            $locked = SupportTicket::query()->lockForUpdate()->findOrFail($ticket->id);

            if ($internalNote && ! ($author->can('support.edit') || $author->can('support.assign'))) {
                throw new \DomainException('Only support staff may post internal notes.');
            }

            $reply = SupportTicketReply::create([
                'support_ticket_id' => $locked->id,
                'user_id' => $author->id,
                'message' => $message,
                'is_internal_note' => $internalNote,
                'created_at' => now(),
            ]);

            $updates = [];
            if (! $internalNote && ! $locked->first_responded_at && (int) $author->id !== (int) $locked->created_by) {
                $updates['first_responded_at'] = now();
            }

            if ($newStatus && array_key_exists($newStatus, SupportTicket::STATUSES)) {
                $updates['status'] = $newStatus;
                if (in_array($newStatus, ['resolved', 'closed'], true) && ! $locked->resolved_at) {
                    $updates['resolved_at'] = now();
                }
            } elseif ($locked->status === 'open' && ! $internalNote && (int) $author->id !== (int) $locked->created_by) {
                $updates['status'] = 'in_progress';
            }

            if ($updates !== []) {
                $locked->update($updates);
            }

            return $reply;
        });
    }
}
