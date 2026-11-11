<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CannedReply;
use App\Models\Ticket;
use App\Services\NotificationService;
use App\Services\OutgoingWebhookService;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function index()
    {
        $tickets = Ticket::query()->with('user')->latest()->paginate(20);

        return view('admin.tickets.index', compact('tickets'));
    }

    public function show(Ticket $ticket)
    {
        $ticket->load('user', 'service.product', 'replies.user', 'replies.attachments');
        $canned = CannedReply::query()->latest()->take(20)->get();

        return view('admin.tickets.show', compact('ticket', 'canned'));
    }

    public function reply(Request $request, Ticket $ticket, NotificationService $notifications)
    {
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
            $path = $file->store('ticket-attachments', 'public');

            $reply->attachments()->create([
                'path' => $path,
                'filename' => $file->getClientOriginalName(),
                'filesize' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
            ]);
        }

        $ticket->update(['status' => 'answered']);

        $notifications->send('ticket.reply', $ticket->user, ['ticket' => $ticket]);
        app(OutgoingWebhookService::class)->dispatch('ticket.reply', [
            'ticket_id' => $ticket->id, 'subject' => $ticket->subject,
        ]);

        return back();
    }

    public function close(Ticket $ticket)
    {
        $ticket->update(['status' => 'closed']);
        ActivityLog::record('ticket.closed', $ticket);

        return back()->with('status', __('Ticket closed.'));
    }
}
