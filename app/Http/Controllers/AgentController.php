<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\TicketNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AgentController extends Controller
{
    public function dashboard(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isAgent(), 403);

        $scope = $this->visibleTickets($user);

        return view('agent.dashboard', [
            'openCount' => (clone $scope)->whereIn('status', ['open', 'new'])->count(),
            'overdueCount' => (clone $scope)->whereNotNull('due_at')->where('due_at', '<', now())->where('status', '!=', 'closed')->count(),
            'myCount' => (clone $scope)->where('assigned_user_id', $user->id)->count(),
            'closedToday' => (clone $scope)->whereDate('closed_at', today())->count(),
            'tickets' => $scope->with(['requester', 'department', 'priority', 'assignee'])->latest('updated_at')->limit(12)->get(),
        ]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isAgent(), 403);

        $status = $request->query('status', 'open');
        $query = $this->visibleTickets($user)->with(['requester', 'department', 'priority', 'assignee']);

        if ($status === 'my') {
            $query->where('assigned_user_id', $user->id);
        } elseif ($status === 'overdue') {
            $query->whereNotNull('due_at')->where('due_at', '<', now())->where('status', '!=', 'closed');
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        return view('agent.index', [
            'tickets' => $query->latest('updated_at')->paginate(25)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $user = $request->user();
        abort_unless($user->isAgent() && $ticket->isVisibleTo($user), 404);

        return view('agent.show', [
            'ticket' => $ticket->load(['requester', 'department', 'helpTopic', 'priority', 'slaPlan', 'assignee', 'messages.user']),
            'agents' => $this->assignableAgents($ticket)->get(),
        ]);
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAgent() && $ticket->isVisibleTo($user), 404);

        $data = $request->validate([
            'action' => ['nullable', 'in:assign,status'],
            'status' => ['nullable', 'in:open,answered,closed'],
            'assigned_user_id' => ['nullable', 'exists:users,id'],
        ]);

        if (! blank($data['assigned_user_id'] ?? null) && ! $this->assignableAgents($ticket)->whereKey($data['assigned_user_id'])->exists()) {
            throw ValidationException::withMessages([
                'assigned_user_id' => 'Select an active agent with access to this ticket department.',
            ]);
        }

        $previousAssignee = $ticket->assigned_user_id;
        $action = $data['action'] ?? 'combined';

        if ($action === 'assign') {
            $ticket->update([
                'assigned_user_id' => $data['assigned_user_id'] ?: null,
            ]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'user_id' => $user->id,
                'event' => 'ticket.assigned',
                'properties' => ['assigned_user_id' => $ticket->assigned_user_id],
            ]);

            if ((int) $previousAssignee !== (int) $ticket->assigned_user_id && $ticket->assigned_user_id) {
                app(TicketNotifier::class)->notifyDepartmentAgents($ticket, 'assigned', $user->name);
            }

            return back()->with('status', 'Ticket assigned.');
        }

        if ($action === 'status') {
            if (blank($data['status'] ?? null)) {
                throw ValidationException::withMessages([
                    'status' => 'Select a ticket status.',
                ]);
            }

            if ($data['status'] === 'closed') {
                throw ValidationException::withMessages([
                    'status' => 'Close a ticket by posting a reply with the ticket status set to Closed.',
                ]);
            }

            $ticket->update([
                'status' => $data['status'],
                'closed_at' => null,
            ]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'user_id' => $user->id,
                'event' => 'ticket.status_changed',
                'properties' => ['status' => $data['status']],
            ]);

            return back()->with('status', 'Ticket status updated.');
        }

        if (
            (int) $previousAssignee !== (int) ($data['assigned_user_id'] ?? null)
            && ($data['status'] ?? null) === 'closed'
        ) {
            throw ValidationException::withMessages([
                'status' => 'Assigning a ticket and closing it must be done as separate actions.',
            ]);
        }

        $ticket->update([
            'status' => $data['status'] ?? $ticket->status,
            'assigned_user_id' => ($data['assigned_user_id'] ?? null) ?: null,
            'closed_at' => ($data['status'] ?? $ticket->status) === 'closed' ? now() : null,
        ]);

        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'event' => 'ticket.updated',
            'properties' => $data,
        ]);

        if ((int) $previousAssignee !== (int) $ticket->assigned_user_id && $ticket->assigned_user_id) {
            app(TicketNotifier::class)->notifyDepartmentAgents($ticket, 'assigned', $user->name);
        }

        return back()->with('status', 'Ticket updated.');
    }

    public function message(Request $request, Ticket $ticket): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAgent() && $ticket->isVisibleTo($user), 404);

        $data = $request->validate([
            'type' => ['required', 'in:reply,note'],
            'status' => ['nullable', 'in:open,answered,closed'],
            'body' => ['required', 'string', 'min:3', 'max:8000'],
            'attachments.*' => ['nullable', 'file', 'max:5120', 'mimes:pdf,png,jpg,jpeg,txt,doc,docx,xls,xlsx'],
        ]);

        $message = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'type' => $data['type'],
            'body' => $data['body'],
            'attachments' => $this->storeAttachments($request),
        ]);

        if ($data['type'] === 'reply') {
            $previousStatus = $ticket->status;
            $nextStatus = $data['status'] ?? ($ticket->status === 'closed' ? 'closed' : 'answered');
            $activity = match (true) {
                $nextStatus === 'closed' => 'closed',
                $previousStatus === 'closed' && $nextStatus !== 'closed' => 'reopened',
                default => 'reply',
            };

            $ticket->update([
                'status' => $nextStatus,
                'closed_at' => $nextStatus === 'closed' ? now() : null,
            ]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'user_id' => $user->id,
                'event' => match ($activity) {
                    'closed' => 'ticket.closed_with_reply',
                    'reopened' => 'ticket.reopened_with_reply',
                    default => 'ticket.replied',
                },
                'properties' => ['status' => $nextStatus, 'previous_status' => $previousStatus],
            ]);

            app(TicketNotifier::class)->notifyRequesterReply($ticket->fresh(), $message, $user->name, $activity);
        }

        return back()->with('status', ucfirst($data['type']).' added.');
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

    private function visibleTickets(User $user)
    {
        $query = Ticket::query();

        if (! $user->isAdmin()) {
            $query->where(function ($q) use ($user): void {
                $departmentIds = $user->departments()->pluck('departments.id');

                $q->whereIn('department_id', $departmentIds)
                    ->orWhere('department_id', $user->department_id)
                    ->orWhere('assigned_user_id', $user->id);
            });
        }

        return $query;
    }

    private function assignableAgents(Ticket $ticket)
    {
        return User::query()
            ->whereIn('role', ['admin', 'agent', 'manager'])
            ->where('active', true)
            ->where(function ($query) use ($ticket): void {
                $query->where('role', 'admin')
                    ->orWhere('department_id', $ticket->department_id)
                    ->orWhereHas('departments', fn ($departments) => $departments->where('departments.id', $ticket->department_id));
            })
            ->orderBy('name');
    }
}
