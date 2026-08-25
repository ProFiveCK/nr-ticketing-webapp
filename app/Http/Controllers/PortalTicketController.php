<?php

namespace App\Http\Controllers;

use App\Models\HelpTopic;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\TicketNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PortalTicketController extends Controller
{
    public function home(): View
    {
        return view('portal.home');
    }

    public function create(): View
    {
        return view('portal.create', [
            'helpTopics' => HelpTopic::with(['department', 'priority', 'slaPlan'])->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:60'],
            'help_topic_id' => ['required', 'exists:help_topics,id'],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'min:10', 'max:8000'],
            'attachments.*' => ['nullable', 'file', 'max:5120', 'mimes:pdf,png,jpg,jpeg,txt,doc,docx,xls,xlsx'],
        ]);

        $ticket = DB::transaction(function () use ($request, $data): Ticket {
            $topic = HelpTopic::with(['priority', 'slaPlan'])->findOrFail($data['help_topic_id']);
            $requester = User::firstOrCreate(
                ['email' => $data['email']],
                ['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'password' => str()->password(32), 'role' => 'requester']
            );

            $ticket = Ticket::create([
                'subject' => $data['subject'],
                'requester_id' => $requester->id,
                'department_id' => $topic->department_id,
                'help_topic_id' => $topic->id,
                'priority_id' => $topic->priority_id,
                'sla_plan_id' => $topic->sla_plan_id,
                'due_at' => $topic->slaPlan ? now()->addHours($topic->slaPlan->resolution_hours) : null,
            ]);

            TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => $requester->id,
                'type' => 'reply',
                'body' => $data['body'],
                'attachments' => $this->storeAttachments($request),
            ]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'user_id' => $requester->id,
                'event' => 'ticket.created',
                'properties' => ['source' => 'portal'],
            ]);

            return $ticket;
        });

        app(TicketNotifier::class)->notifyDepartmentAgents($ticket);

        return redirect()->route('portal.ticket.show', $ticket->uuid)->with('status', 'Ticket '.$ticket->number.' was submitted.');
    }

    public function show(Ticket $ticket): View
    {
        $ticket->load(['requester', 'department', 'helpTopic', 'priority', 'messages.user']);

        return view('portal.show', ['ticket' => $ticket]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'body' => ['required', 'string', 'min:3', 'max:8000'],
            'attachments.*' => ['nullable', 'file', 'max:5120', 'mimes:pdf,png,jpg,jpeg,txt,doc,docx,xls,xlsx'],
        ]);

        if (! hash_equals(strtolower($ticket->requester->email), strtolower($data['email']))) {
            abort(404);
        }

        TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $ticket->requester_id,
            'type' => 'reply',
            'body' => $data['body'],
            'attachments' => $this->storeAttachments($request),
        ]);

        if ($ticket->status === 'closed') {
            $ticket->update(['status' => 'open', 'closed_at' => null]);
        }

        app(TicketNotifier::class)->notifyDepartmentAgents($ticket, 'reply', $ticket->requester->name);

        return back()->with('status', 'Reply added.');
    }

    private function storeAttachments(Request $request): array
    {
        $stored = [];
        foreach ($request->file('attachments', []) as $file) {
            if (! $file) {
                continue;
            }

            $stored[] = [
                'name' => $file->getClientOriginalName(),
                'path' => $file->store('ticket-attachments'),
                'size' => $file->getSize(),
            ];
        }

        return $stored;
    }

}
