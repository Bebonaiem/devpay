<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
    ) {}

    /**
     * Attach an in-memory PDF via a temp file on the local disk.
     * Queued mailables serialize by file path, never by raw bytes
     * (binary payloads break queue JSON encoding); the file is
     * pruned by billing:prune-logs after a week.
     */
    public function attachPdf(string $bytes, string $name): static
    {
        $path = 'mail-attachments/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $this->attach(Storage::disk('local')->path($path), ['as' => $name, 'mime' => 'application/pdf']);

        return $this;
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
