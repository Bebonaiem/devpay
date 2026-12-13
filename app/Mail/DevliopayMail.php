<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Single branded envelope for every Devliopay email.
 * Keeps one distinctive design instead of a dozen look-alikes.
 * Queued: with QUEUE_CONNECTION=sync (dev) it sends immediately;
 * in production run a queue worker for background delivery.
 */
class DevliopayMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, string>  $lines  HTML-safe body paragraphs
     * @param  array<int, array{0: string, 1: string}>  $rows  Label/value spec rows
     * @param  array<int, array{name: string, bytes: string, mime: string}>  $fileAttachments
     */
    public function __construct(
        public string $subjectLine,
        public string $title,
        public string $greeting = '',
        public array $lines = [],
        public array $rows = [],
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public string $outro = '',
        public string $tag = '',
        public string $mailLocale = 'en',
        public array $fileAttachments = [],
    ) {
        // Mailable attachments live on the inherited $attachments
        // property (the Envelope has no attachments parameter).
        $this->attachments = collect($this->fileAttachments)
            ->map(fn (array $file) => Attachment::fromData($file['bytes'], $file['name'])->withMime($file['mime']))
            ->all();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.devliopay', with: [
            'siteName' => Setting::get('site.name', config('app.name')),
            'footerNote' => $this->mailLocale === 'ar'
                ? 'أنت تستلم هذا لأن لديك حسابًا لدينا.'
                : 'You receive this because you have an account with us.',
        ]);
    }
}
