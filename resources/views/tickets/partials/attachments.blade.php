@if(! empty($message->attachments))
    <div class="attachment-list" aria-label="Attachments">
        @foreach($message->attachments as $index => $attachment)
            <a class="attachment-link" href="{{ route('tickets.attachments.show', [$ticket->uuid, $message, $index]) }}">
                <span>{{ $attachment['name'] ?? 'Attachment' }}</span>
                @if(! empty($attachment['size']))
                    <small>{{ number_format($attachment['size'] / 1024, 1) }} KB</small>
                @endif
            </a>
        @endforeach
    </div>
@endif
