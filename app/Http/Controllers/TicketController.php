<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\OutgoingWebhookService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TicketController extends Controller
{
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

        foreach ($request->file('attachments', []) as $file) {
            $path = $file->store('ticket-attachments');

            $reply->attachments()->create([
                'path' => $path,
                'filename' => $file->getClientOriginalName(),
                'filesize' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
            ]);
        }

        $notifications = app(NotificationService::class);
        $notifications->send('ticket.created', $ticket->user, ['ticket' => $ticket]);
        app(OutgoingWebhookService::class)->dispatch('ticket.created', [
            'ticket_id' => $ticket->id, 'subject' => $ticket->subject,
        ]);

        foreach (User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'support']))->get() as $staff) {
            $notifications->send('ticket.created', $staff, ['ticket' => $ticket, 'admin' => true]);
        }

        return redirect()->route('tickets.show', $ticket);
    }

    public function show(Ticket $ticket)
    {
        abort_unless($ticket->user_id === auth()->id(), 403);
        $ticket->load(['service.product', 'replies.user', 'replies.attachments']);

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

        foreach ($request->file('attachments', []) as $file) {
            $path = $file->store('ticket-attachments');

            $reply->attachments()->create([
                'path' => $path,
                'filename' => $file->getClientOriginalName(),
                'filesize' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
            ]);
        }

        $ticket->update(['status' => 'open']);

        foreach (User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'support']))->get() as $staff) {
            $notifications->send('ticket.reply', $staff, ['ticket' => $ticket->fresh(), 'admin' => true]);
        }

        app(OutgoingWebhookService::class)->dispatch('ticket.reply', [
            'ticket_id' => $ticket->id, 'subject' => $ticket->subject,
        ]);

        return back();
    }

    public function close(Ticket $ticket)
    {
        abort_unless($ticket->user_id === auth()->id(), 403);

        $ticket->update(['status' => 'closed']);

        return back()->with('status', __('Ticket closed.'));
    }

    /** Serve a ticket attachment: owner or staff only (files are private). */
    public function attachment(Ticket $ticket, TicketAttachment $attachment)
    {
        $user = auth()->user();
        abort_unless($ticket->user_id === $user->id || $user->isStaff(), 403);
        abort_unless($attachment->reply?->ticket_id === $ticket->id, 404);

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
