<?php

namespace App\Http\Controllers\Concerns;

use App\Models\TicketReply;
use Illuminate\Http\Request;

/**
 * Shared ticket-attachment handling for the client and admin ticket
 * controllers: files go to the private local disk and are served
 * only through the authenticated attachment route.
 */
trait StoresTicketAttachments
{
    protected function storeAttachments(Request $request, TicketReply $reply): void
    {
        foreach ($request->file('attachments', []) as $file) {
            $path = $file->store('ticket-attachments');

            $reply->attachments()->create([
                'path' => $path,
                'filename' => $file->getClientOriginalName(),
                'filesize' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
            ]);
        }
    }
}
