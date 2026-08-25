@php
    $heading = match ($activity) {
        'reply' => 'A requester has replied to a ticket.',
        'assigned' => 'A ticket assignment has changed.',
        default => 'A new support ticket has been created.',
    };
@endphp
{{ $heading }}

Ticket: {{ $ticket->number }}
Subject: {{ $ticket->subject }}
Status: {{ ucfirst($ticket->status) }}
Department: {{ $ticket->department->name }}
Help topic: {{ $ticket->helpTopic->name }}
Priority: {{ $ticket->priority->name }}
Requester: {{ $ticket->requester->name }} <{{ $ticket->requester->email }}>
Assignee: {{ $ticket->assignee?->name ?? 'Unassigned' }}
@if($actorName)
Updated by: {{ $actorName }}
@endif

Open ticket:
{{ route('agent.tickets.show', $ticket) }}
