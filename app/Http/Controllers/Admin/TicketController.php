<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\StoresTicketAttachments;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CannedReply;
use App\Models\Ticket;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\OutgoingWebhookService;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    use StoresTicketAttachments;

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $department = trim((string) $request->query('department', ''));
        $assignedTo = trim((string) $request->query('assigned_to', ''));

        $tickets = Ticket::query()
            ->with(['user', 'assignee'])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('id', $q)
                        ->orWhere('subject', 'like', "%{$q}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
                        ->orWhereHas('replies', fn ($r) => $r->where('message', 'like', "%{$q}%"));
                });
            })
            ->when(in_array($status, ['open', 'answered', 'client-reply', 'closed'], true), fn ($query) => $query->where('status', $status))
            ->when(in_array($priority, ['low', 'medium', 'high'], true), fn ($query) => $query->where('priority', $priority))
            ->when(in_array($department, Ticket::DEPARTMENTS, true), fn ($query) => $query->where('department', $department))
            ->when($assignedTo === 'unassigned', fn ($query) => $query->whereNull('assigned_to'))
            ->when(ctype_digit($assignedTo), fn ($query) => $query->where('assigned_to', (int) $assignedTo))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $staff = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'support']))
            ->orderBy('name')
            ->get(['id', 'name']);

        $repliedTickets = Ticket::query()->whereNotNull('first_staff_reply_at')->get(['created_at', 'first_staff_reply_at']);
        $avgSla = $repliedTickets->isNotEmpty()
            ? (int) round($repliedTickets->avg(fn (Ticket $t) => $t->firstResponseMinutes() ?? 0))
            : null;
        $avgCsat = Ticket::query()->whereNotNull('csat_rating')->avg('csat_rating');

        $stats = [
            'open' => Ticket::query()->whereIn('status', ['open', 'client-reply'])->count(),
            'unassigned' => Ticket::query()->whereIn('status', ['open', 'client-reply'])->whereNull('assigned_to')->count(),
            'avg_sla_min' => $avgSla,
            'avg_csat' => $avgCsat !== null ? round((float) $avgCsat, 1) : null,
            'csat_count' => Ticket::query()->whereNotNull('csat_rating')->count(),
        ];

        return view('admin.tickets.index', compact('tickets', 'staff', 'stats'));
    }

    public function show(Ticket $ticket)
    {
        $ticket->load('user', 'assignee', 'service.product', 'replies.user', 'replies.attachments');
        $canned = CannedReply::query()->latest()->take(20)->get();
        $staff = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'support']))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.tickets.show', compact('ticket', 'canned', 'staff'));
    }

    public function assign(Request $request, Ticket $ticket)
    {
        $data = $request->validate([
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $assigneeId = $data['assigned_to'] ?? null;

        if ($assigneeId !== null) {
            $assignee = User::query()->find($assigneeId);
            abort_unless($assignee && $assignee->isStaff(), 422, __('Tickets can only be assigned to staff members.'));
        }

        $ticket->update(['assigned_to' => $assigneeId]);
        ActivityLog::record('ticket.assigned', $ticket, ['assigned_to' => $assigneeId]);

        return back()->with('status', __('Ticket assignment updated.'));
    }

    public function reply(Request $request, Ticket $ticket, NotificationService $notifications)
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'internal' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'max:5120', 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,log'],
        ]);

        $internal = $request->boolean('internal');

        $reply = $ticket->replies()->create([
            'user_id' => auth()->id(),
            'message' => $data['message'],
            'is_internal' => $internal,
        ]);

        $this->storeAttachments($request, $reply);

        if (! $internal) {
            $updates = ['status' => 'answered'];
            if (! $ticket->first_staff_reply_at) {
                $updates['first_staff_reply_at'] = now();
            }
            if (! $ticket->assigned_to) {
                $updates['assigned_to'] = auth()->id();
            }
            $ticket->update($updates);

            $notifications->send('ticket.reply', $ticket->user, ['ticket' => $ticket]);
            app(OutgoingWebhookService::class)->dispatch('ticket.reply', [
                'ticket_id' => $ticket->id, 'subject' => $ticket->subject,
            ], $ticket->user_id);
        }

        return back();
    }

    public function close(Ticket $ticket)
    {
        $ticket->update(['status' => 'closed', 'closed_at' => now()]);
        ActivityLog::record('ticket.closed', $ticket);

        return back()->with('status', __('Ticket closed.'));
    }
}
