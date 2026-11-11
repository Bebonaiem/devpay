<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketAttachment extends Model
{
    protected $fillable = ['ticket_reply_id', 'path', 'filename', 'filesize', 'mime_type'];

    public function reply(): BelongsTo
    {
        return $this->belongsTo(TicketReply::class, 'ticket_reply_id');
    }

    public function canPreview(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}
