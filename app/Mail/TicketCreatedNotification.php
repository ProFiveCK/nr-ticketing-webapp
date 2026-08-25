<?php

namespace App\Mail;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketCreatedNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Ticket $ticket)
    {
        $this->ticket->loadMissing(['department', 'helpTopic', 'priority', 'requester']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New ticket '.$this->ticket->number.': '.$this->ticket->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.ticket-created',
        );
    }
}
