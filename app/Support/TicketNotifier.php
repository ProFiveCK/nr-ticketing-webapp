<?php

namespace App\Support;

use App\Mail\TicketActivityNotification;
use App\Mail\TicketRequesterReplyNotification;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class TicketNotifier
{
    public function notifyDepartmentAgents(Ticket $ticket, string $activity = 'created', ?string $actorName = null): void
    {
        $ticket->loadMissing(['department', 'helpTopic', 'priority', 'requester']);

        $recipients = User::query()
            ->where('active', true)
            ->whereIn('role', ['admin', 'manager', 'agent'])
            ->where(function ($query) use ($ticket): void {
                $query->where('department_id', $ticket->department_id)
                    ->orWhere('role', 'admin')
                    ->orWhereHas('departments', fn ($departments) => $departments->where('departments.id', $ticket->department_id));
            })
            ->pluck('email')
            ->filter()
            ->unique()
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        try {
            MailSettings::apply();
            Mail::to($recipients->all())->send(new TicketActivityNotification($ticket, $activity, $actorName));
        } catch (\Throwable $exception) {
            Log::warning('Failed to send ticket notification.', [
                'ticket_id' => $ticket->id,
                'activity' => $activity,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function notifyRequesterReply(Ticket $ticket, TicketMessage $message, string $agentName, string $activity = 'reply'): void
    {
        $ticket->loadMissing('requester');

        if (blank($ticket->requester?->email)) {
            return;
        }

        try {
            MailSettings::apply();
            Mail::to($ticket->requester->email)->send(new TicketRequesterReplyNotification($ticket, $message, $agentName, $ticket->status, $activity));
        } catch (\Throwable $exception) {
            Log::warning('Failed to send requester ticket reply notification.', [
                'ticket_id' => $ticket->id,
                'message_id' => $message->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
