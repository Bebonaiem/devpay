<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\StoresTicketAttachments;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\OutgoingWebhookService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TicketController extends Controller
{
    use StoresTicketAttachments;

    public function index()
    {
        $tickets = auth()->user()->tickets()->paginate(15);

        return view('tickets.index', compact('tickets'));
    }

    public function create()
    {
        $services = auth()->user()->services()->with('product')->whereIn('status', ['active', 'suspended'])->get();

        return view('tickets.create', compact('services'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'priority' => ['required', 'in:low,medium,high'],
            'department' => ['nullable', 'string', 'in:'.implode(',', Ticket::DEPARTMENTS)],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'message' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'max:5120', 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,log'],
        ]);

        $serviceId = $data['service_id'] ?? null;

        if ($serviceId) {
            abort_unless(
                auth()->user()->services()->whereKey($serviceId)->exists(),
                403
            );
        }

        $ticket = Ticket::query()->create([
            'user_id' => auth()->id(),
            'subject' => $data['subject'],
            'priority' => $data['priority'],
            'department' => $data['department'] ?? null,
            'service_id' => $serviceId,
        ]);

        $reply = $ticket->replies()->create([
            'user_id' => auth()->id(),
            'message' => $data['message'],
        ]);

        $this->storeAttachments($request, $reply);

        $notifications = app(NotificationService::class);
        $notifications->send('ticket.created', $ticket->user, ['ticket' => $ticket]);
        app(OutgoingWebhookService::class)->dispatch('ticket.created', [
            'ticket_id' => $ticket->id, 'subject' => $ticket->subject,
        ], $ticket->user_id);

        foreach (User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'support']))->get() as $staff) {
            $notifications->send('ticket.created', $staff, ['ticket' => $ticket, 'admin' => true]);
        }

        return redirect()->route('tickets.show', $ticket);
    }

    public function show(Ticket $ticket)
    {
        abort_unless($ticket->user_id === auth()->id(), 403);
        $ticket->load([
            'service.product',
            'replies' => fn ($q) => $q->where('is_internal', false),
            'replies.user',
            'replies.attachments',
        ]);

        return view('tickets.show', compact('ticket'));
    }

    public function reply(Request $request, Ticket $ticket, NotificationService $notifications)
    {
        abort_unless($ticket->user_id === auth()->id() && $ticket->status !== 'closed', 403);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'max:5120', 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,log'],
        ]);

        $reply = $ticket->replies()->create([
            'user_id' => auth()->id(),
            'message' => $data['message'],
        ]);

        $this->storeAttachments($request, $reply);

        $ticket->update(['status' => 'open']);

        foreach (User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'support']))->get() as $staff) {
            $notifications->send('ticket.reply', $staff, ['ticket' => $ticket->fresh(), 'admin' => true]);
        }

        app(OutgoingWebhookService::class)->dispatch('ticket.reply', [
            'ticket_id' => $ticket->id, 'subject' => $ticket->subject,
        ], $ticket->user_id);

        return back();
    }

    public function reopen(Request $request, Ticket $ticket, NotificationService $notifications)
    {
        abort_unless($ticket->user_id === auth()->id(), 403);

        if ($ticket->status !== 'closed') {
            return back()->withErrors(['ticket' => __('Only closed tickets can be reopened.')]);
        }

        $ticket->update(['status' => 'open', 'closed_at' => null]);

        foreach (User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'support']))->get() as $staff) {
            $notifications->send('ticket.reopened', $staff, ['ticket' => $ticket->fresh(), 'admin' => true]);
        }

        app(OutgoingWebhookService::class)->dispatch('ticket.reopened', [
            'ticket_id' => $ticket->id, 'subject' => $ticket->subject,
        ], $ticket->user_id);

        return back()->with('status', __('Ticket reopened.'));
    }

    public function close(Ticket $ticket)
    {
        abort_unless($ticket->user_id === auth()->id(), 403);

        $ticket->update(['status' => 'closed', 'closed_at' => now()]);

        return back()->with('status', __('Ticket closed.'));
    }

    /** Customer CSAT rating after a ticket is closed. */
    public function rate(Request $request, Ticket $ticket)
    {
        abort_unless($ticket->user_id === auth()->id(), 403);
        abort_unless($ticket->status === 'closed', 422, __('Only closed tickets can be rated.'));

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $ticket->update([
            'csat_rating' => (int) $data['rating'],
            'csat_comment' => trim((string) ($data['comment'] ?? '')) ?: null,
        ]);

        return back()->with('status', __('Thanks for rating our support!'));
    }

    /** Serve a ticket attachment: owner or staff only (files are private). */
    public function attachment(Ticket $ticket, TicketAttachment $attachment)
    {
        $user = auth()->user();
        abort_unless($ticket->user_id === $user->id || $user->isStaff(), 403);
        abort_unless($attachment->reply?->ticket_id === $ticket->id, 404);
        abort_if($attachment->reply->is_internal && ! $user->isStaff(), 403);

        $disk = Storage::disk('local');

        if (! $disk->exists($attachment->path)) {
            // Legacy uploads from before attachments went private.
            $disk = Storage::disk('public');
        }

        abort_unless($disk->exists($attachment->path), 404);

        return response()->file($disk->path($attachment->path), [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
