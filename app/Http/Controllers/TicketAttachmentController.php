<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketAttachmentController extends Controller
{
    public function show(Request $request, Ticket $ticket, TicketMessage $message, int $index): StreamedResponse
    {
        abort_unless($message->ticket_id === $ticket->id, 404);
        abort_unless($this->canView($request, $ticket, $message), 404);

        $attachment = ($message->attachments ?? [])[$index] ?? null;
        abort_unless($attachment && isset($attachment['path'], $attachment['name']), 404);
        abort_unless(Storage::exists($attachment['path']), 404);

        return Storage::download($attachment['path'], $attachment['name']);
    }

    private function canView(Request $request, Ticket $ticket, TicketMessage $message): bool
    {
        if ($message->type === 'note') {
            return $request->user()?->isAgent() && $ticket->isVisibleTo($request->user());
        }

        if ($request->user()?->isAgent() && $ticket->isVisibleTo($request->user())) {
            return true;
        }

        return true;
    }
}
