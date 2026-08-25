@extends('layouts.app')

@section('content')
<section class="workspace">
    <aside class="sidebar">
        <h2>{{ $ticket->number }}</h2>
        <p class="badge">{{ ucfirst($ticket->status) }}</p>
        <dl>
            <div><dt>Department</dt><dd>{{ $ticket->department->name }}</dd></div>
            <div><dt>Topic</dt><dd>{{ $ticket->helpTopic->name }}</dd></div>
            <div><dt>Priority</dt><dd>{{ $ticket->priority->name }}</dd></div>
            <div><dt>Requester</dt><dd>{{ $ticket->requester->name }}</dd></div>
        </dl>
    </aside>
    <section class="ticket-thread">
        <h1>{{ $ticket->subject }}</h1>
        @foreach($ticket->messages as $message)
            @continue($message->type === 'note')
            <article class="message">
                <header><strong>{{ $message->user?->name ?? 'System' }}</strong><span>{{ $message->created_at->format('d M Y H:i') }}</span></header>
                <p>{{ $message->body }}</p>
                @include('tickets.partials.attachments', ['ticket' => $ticket, 'message' => $message])
            </article>
        @endforeach
        <form method="post" action="{{ route('portal.ticket.reply', $ticket->uuid) }}" enctype="multipart/form-data" class="reply-box">
            @csrf
            <label>Your email <input type="email" name="email" required></label>
            <label>Reply <textarea name="body" rows="5" required></textarea></label>
            <label>Attachments <input type="file" name="attachments[]" multiple></label>
            <button class="button primary" type="submit">Add reply</button>
        </form>
    </section>
</section>
@endsection
