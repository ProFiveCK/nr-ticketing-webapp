Hello {{ $ticket->requester->name }},

@if($activity === 'closed')
{{ $agentName }} has responded to and closed your support ticket.
@elseif($activity === 'reopened')
{{ $agentName }} has responded to and reopened your support ticket.
@else
{{ $agentName }} has responded to your support ticket.
@endif

Ticket: {{ $ticket->number }}
Subject: {{ $ticket->subject }}
Department: {{ $ticket->department->name }}
Status: {{ ucfirst($ticket->status) }}

Response:
{{ $ticketMessage->body }}

View ticket:
{{ route('portal.ticket.show', $ticket->uuid) }}
