A new support ticket has been submitted.

Ticket: {{ $ticket->number }}
Subject: {{ $ticket->subject }}
Department: {{ $ticket->department->name }}
Help topic: {{ $ticket->helpTopic->name }}
Priority: {{ $ticket->priority->name }}
Requester: {{ $ticket->requester->name }} <{{ $ticket->requester->email }}>

Open ticket: {{ route('agent.tickets.show', $ticket) }}
