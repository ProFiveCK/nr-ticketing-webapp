<?php

namespace App\Mail;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketActivityNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public string $activity,
        public ?string $actorName = null,
    ) {
        $this->ticket->loadMissing(['department', 'helpTopic', 'priority', 'requester', 'assignee']);
    }

    public function envelope(): Envelope
    {
        $prefix = match ($this->activity) {
            'reply' => 'New requester reply',
            'assigned' => 'Ticket assigned',
            default => 'New ticket',
        };

        return new Envelope(
            subject: $prefix.' '.$this->ticket->number.': '.$this->ticket->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.agents.ticket-activity',
        );
    }
}
