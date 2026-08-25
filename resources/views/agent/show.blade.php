@extends('layouts.app')

@section('content')
<section class="workspace">
    <aside class="sidebar">
        <h2>{{ $ticket->number }}</h2>
        <p class="badge">{{ ucfirst($ticket->status) }}</p>
        <dl>
            <div><dt>Requester</dt><dd>{{ $ticket->requester->name }}<br>{{ $ticket->requester->email }}</dd></div>
            <div><dt>Department</dt><dd>{{ $ticket->department->name }}</dd></div>
            <div><dt>Topic</dt><dd>{{ $ticket->helpTopic->name }}</dd></div>
            <div><dt>SLA</dt><dd>{{ $ticket->slaPlan?->name ?? 'None' }}</dd></div>
            <div><dt>Due</dt><dd>{{ $ticket->due_at?->format('d M Y H:i') ?? 'Not set' }}</dd></div>
        </dl>
        <form method="post" action="{{ route('agent.tickets.update', $ticket) }}" class="stack ticket-control-block">
            @csrf
            @method('PATCH')
            <input type="hidden" name="action" value="assign">
            <label>Assignee
                <select name="assigned_user_id">
                    <option value="">Unassigned</option>
                    @foreach($agents as $agent)
                        <option value="{{ $agent->id }}" @selected($ticket->assigned_user_id === $agent->id)>{{ $agent->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button" type="submit">Save assignment</button>
        </form>
    </aside>
    <section class="ticket-thread">
        <div class="ticket-titlebar">
            <p class="eyebrow">{{ $ticket->number }}</p>
            <h1>{{ $ticket->subject }}</h1>
        </div>
        @foreach($ticket->messages as $message)
            <article @class(['message', 'internal' => $message->type === 'note'])>
                <header>
                    <strong>{{ $message->user?->name ?? 'System' }}</strong>
                    <span>{{ ucfirst($message->type) }} - {{ $message->created_at->format('d M Y H:i') }}</span>
                </header>
                <p>{{ $message->body }}</p>
                @include('tickets.partials.attachments', ['ticket' => $ticket, 'message' => $message])
            </article>
        @endforeach
        @php($composerStatus = $ticket->status === 'closed' ? 'closed' : 'answered')
        <form method="post" action="{{ route('agent.tickets.message', $ticket) }}" enctype="multipart/form-data" class="reply-box">
            @csrf
            <div class="composer-tabs" role="tablist" aria-label="Message type">
                <label><input type="radio" name="type" value="reply" checked> <span>Post Reply</span></label>
                <label><input type="radio" name="type" value="note"> <span>Post Internal Note</span></label>
            </div>
            <label>Message <textarea name="body" rows="6" required></textarea></label>
            <label>Attachments <input type="file" name="attachments[]" multiple></label>
            <label>Ticket status
                <select name="status">
                    @foreach(['open', 'answered', 'closed'] as $status)
                        <option value="{{ $status }}" @selected($composerStatus === $status)>{{ ucfirst($status) }}{{ $ticket->status === $status ? ' (current)' : '' }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button primary" type="submit">Post reply</button>
        </form>
    </section>
</section>
@endsection
