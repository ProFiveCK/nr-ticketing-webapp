<section class="table-panel">
    <table class="ticket-list-table">
        <thead>
            <tr>
                <th>Ticket</th>
                <th>Subject</th>
                <th>Requester</th>
                <th>Department</th>
                <th>Priority</th>
                <th>Status</th>
                <th>Updated</th>
            </tr>
        </thead>
        <tbody>
            @forelse($tickets as $ticket)
                <tr>
                    <td><a href="{{ route('agent.tickets.show', $ticket) }}">{{ $ticket->number }}</a></td>
                    <td>{{ $ticket->subject }}</td>
                    <td>{{ $ticket->requester->name }}</td>
                    <td>{{ $ticket->department->name }}</td>
                    <td><span class="priority-badge" style="--priority-color: {{ $ticket->priority->color }}" title="{{ $ticket->priority->name }}"><span></span>{{ $ticket->priority->name }}</span></td>
                    <td><span class="status-text">{{ ucfirst($ticket->status) }}</span></td>
                    <td>{{ $ticket->updated_at->diffForHumans() }}</td>
                </tr>
            @empty
                <tr><td colspan="7">No tickets found.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
