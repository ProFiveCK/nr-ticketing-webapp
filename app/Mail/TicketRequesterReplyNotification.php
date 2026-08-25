<?php

namespace App\Mail;

use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketRequesterReplyNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public TicketMessage $ticketMessage,
        public string $agentName,
        public string $ticketStatus,
        public string $activity = 'reply',
    ) {
        $this->ticket->loadMissing(['department', 'helpTopic', 'priority', 'requester']);
    }

    public function envelope(): Envelope
    {
        $prefix = match ($this->activity) {
            'closed' => 'Ticket closed',
            'reopened' => 'Ticket reopened',
            default => 'Response to',
        };

        return new Envelope(
            subject: $prefix.' '.$this->ticket->number.': '.$this->ticket->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.requester.ticket-reply',
        );
    }
}
