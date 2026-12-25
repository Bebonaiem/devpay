<?php

namespace App\Services;

use App\Jobs\DeliverChannelNotification;
use App\Mail\DevliopayMail;
use App\Models\EmailLog;
use App\Models\InAppNotification;
use App\Models\Invoice;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Services\Invoice\InvoicePdfService;
use App\Support\Locales;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Event → channels (branded email, Discord webhook, Telegram bot).
 * Configure URLs/tokens at Admin → Settings → Notifications / Email.
 */
class NotificationService
{
    /**
     * @param  array<string, mixed>  $context
     */
    /**
     * Returns true when at least one enabled channel accepted the message
     * (mail queued / chat jobs dispatched), false when nothing was sent.
     */
    public function send(string $event, ?User $user, array $context = []): bool
    {
        try {
            $template = NotificationTemplate::query()->where('event', $event)->first();

            // Disabled template = silence on every channel.
            if ($template && ! $template->active) {
                return false;
            }

            $pref = $user ? NotificationPreference::query()
                ->where('user_id', $user->id)->where('event', $event)->first() : null;

            $mailAllowed = Setting::get('notify.mail_enabled', '1') === '1'
                && ($template?->mail_enabled ?? true)
                && ($pref?->mail_enabled ?? true);
            $channelsAllowed = ($template?->channels_enabled ?? true)
                && ($pref?->channels_enabled ?? true);

            $message = $channelsAllowed ? $this->messageFor($event, $user, $context) : null;

            if ($message === null && ! ($mailAllowed && $user?->email)) {
                return false;
            }

            $sent = false;

            if ($mailAllowed && $user?->email) {
                if ($mail = $this->emailFor($event, $user, $context)) {
                    $this->applyTemplate($mail, $template, $event, $user, $context);

                    try {
                        Mail::to($user->email)->send($mail);
                        $sent = true;
                        $this->logEmail($user, $event, $mail->subjectLine ?? $event, 'sent');
                    } catch (\Throwable $e) {
                        // Sync-queue mail runs inline; a mail failure must
                        // not skip the chat channels below.
                        Log::warning('Notification mail failed', ['event' => $event, 'error' => $e->getMessage()]);
                        $this->logEmail($user, $event, $mail->subjectLine ?? $event, 'failed', $e->getMessage());
                    }
                }
            }

            if ($message !== null && $user !== null) {
                $this->recordInApp($user, $event, $message, $context);
                $this->dispatchUserChatAlerts($user, $message);
            }

            if ($message !== null) {
                if ($webhook = Setting::get('notify.discord_webhook')) {
                    try {
                        DeliverChannelNotification::dispatch('discord', $webhook, '', $message);
                        $sent = true;
                    } catch (\Throwable $e) {
                        // Sync driver runs the job inline; its failure is
                        // already logged by the job — don't lose Telegram.
                        Log::warning('Discord dispatch failed', ['error' => $e->getMessage()]);
                    }
                }

                $bot = Setting::get('notify.telegram_bot_token');
                $chat = Setting::get('notify.telegram_chat_id');

                if ($bot && $chat) {
                    try {
                        // Do not serialize the bot token into jobs/failed_jobs payloads;
                        // DeliverChannelNotification loads it from Setting at runtime.
                        DeliverChannelNotification::dispatch('telegram', $chat, '', $message);
                        $sent = true;
                    } catch (\Throwable $e) {
                        Log::warning('Telegram dispatch failed', ['error' => $e->getMessage()]);
                    }
                }
            }

            return $sent;
        } catch (\Throwable $e) {
            Log::warning('Notification failed', ['event' => $event, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** Send an event to every admin (staff alerts: manual claims, stock-outs, ...). Returns how many were sent. */
    public function sendToAdmins(string $event, array $context = []): int
    {
        $sent = 0;

        $admins = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
            ->get();

        foreach ($admins as $admin) {
            if ($this->send($event, $admin, $context)) {
                $sent++;
            }
        }

        return $sent;
    }

    protected function recordInApp(User $user, string $event, string $message, array $context): void
    {
        try {
            $url = match (true) {
                isset($context['ticket']) => ! empty($context['admin']) ? route('admin.tickets.show', $context['ticket']) : route('tickets.show', $context['ticket']),
                isset($context['invoice']) => route('invoices.show', $context['invoice']),
                isset($context['service']) => route('services.show', $context['service']),
                isset($context['order']) => route('orders.show', $context['order']),
                default => route('dashboard'),
            };

            InAppNotification::query()->create([
                'user_id' => $user->id,
                'event' => $event,
                'title' => mb_substr($message, 0, 255),
                'body' => null,
                'url' => $url,
            ]);
        } catch (\Throwable) {
            // Non-blocking: in-app logging must never disrupt email/chat delivery.
        }
    }

    protected function dispatchUserChatAlerts(User $user, string $message): void
    {
        if ($user->discord_alerts_enabled && $user->discord_webhook_url && OutgoingWebhookService::isSafeUrl($user->discord_webhook_url)) {
            try {
                DeliverChannelNotification::dispatch('discord', $user->discord_webhook_url, '', $message);
            } catch (\Throwable $e) {
                Log::warning('Customer Discord alert failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        if ($user->telegram_alerts_enabled && $user->telegram_chat_id && Setting::get('notify.telegram_bot_token')) {
            try {
                DeliverChannelNotification::dispatch('telegram', $user->telegram_chat_id, '', $message);
            } catch (\Throwable $e) {
                Log::warning('Customer Telegram alert failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }
    }

    protected function logEmail(User $user, string $event, string $subject, string $status, ?string $error = null): void
    {
        try {
            EmailLog::query()->create([
                'user_id' => $user->id,
                'to_email' => $user->email,
                'subject' => mb_substr($subject, 0, 255),
                'event' => $event,
                'status' => $status,
                'error' => $error ? mb_substr($error, 0, 1000) : null,
            ]);
        } catch (\Throwable) {
            // Logging must never break delivery.
        }
    }

    /**
     * Override the email subject / prepend a custom body from the admin template.
     *
     * @param  array<string, mixed>  $context
     */
    protected function applyTemplate(DevliopayMail $mail, ?NotificationTemplate $template, string $event, User $user, array $context): void
    {
        if (! $template) {
            return;
        }

        $flat = $this->templateContext($event, $user, $context);

        if ($subject = $template->render($template->subject, $flat)) {
            $mail->subjectLine = $subject;
        }

        if ($body = $template->render($template->body, $flat)) {
            array_unshift($mail->lines, $body);
        }
    }

    /**
     * Flat :placeholder values shared by every template.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, string>
     */
    public function templateContext(string $event, ?User $user, array $context): array
    {
        $invoice = $context['invoice'] ?? null;
        $service = $context['service'] ?? null;
        $order = $context['order'] ?? null;
        $ticket = $context['ticket'] ?? null;

        return [
            'name' => (string) e($user?->name ?? 'customer'),
            'site' => (string) e(Setting::get('site.name', config('app.name')) ?? 'Devliopay'),
            'invoice_id' => (string) ($invoice?->id ?? ''),
            'total' => (string) ($invoice ? $invoice->total.' '.$invoice->currency : ($context['amount'] ?? '')),
            'amount' => (string) ($context['amount'] ?? ($invoice ? $invoice->total.' '.$invoice->currency : '')),
            'service_id' => (string) ($service?->id ?? ''),
            'date' => (string) ($service?->expires_at?->format('Y-m-d') ?? ''),
            'order_id' => (string) ($order?->id ?? ''),
            'ticket_id' => (string) ($ticket?->id ?? ''),
            'subject' => (string) e($ticket?->subject ?? ''),
            'code' => (string) e($context['code'] ?? ''),
            'product' => (string) e(($context['product'] ?? null)?->name() ?? ($context['product_name'] ?? '')),
            'decision' => (string) e($context['decision'] ?? ''),
            'count' => (string) ($context['count'] ?? ''),
            'reason' => (string) e($context['reason'] ?? ''),
        ];
    }

    protected function locale(?User $user): string
    {
        $locale = $user?->lang ?? app()->getLocale();

        return in_array($locale, Locales::codes(), true) ? $locale : 'en';
    }

    protected function t(string $key, array $replace, ?User $user): string
    {
        return __($key, $replace, $this->locale($user));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    protected function messageFor(string $event, ?User $user, array $context): ?string
    {
        $invoice = $context['invoice'] ?? null;
        $name = str_replace(['@everyone', '@here'], '', $user?->name ?? 'customer');
        $r = [
            'name' => $name,
            'id' => $invoice?->id ?? '',
            'total' => $invoice?->total ?? '',
            'currency' => $invoice?->currency ?? '',
            'reason' => $context['reason'] ?? '',
            'service_id' => $context['service']->id ?? '',
            'date' => isset($context['service']) ? (string) $context['service']->expires_at : '',
            'order_id' => $context['order']->id ?? '',
            'ticket_id' => $context['ticket']->id ?? '',
            'decision' => $context['decision'] ?? '',
            'count' => $context['count'] ?? '',
            'code' => $context['code'] ?? '',
            'amount' => $context['amount'] ?? '',
            'from_name' => $context['from_name'] ?? '',
            'to_name' => $context['to_name'] ?? '',
            'product' => str_replace(['@everyone', '@here'], '', ($context['product'] ?? null)?->name() ?? ($context['product_name'] ?? '')),
            'expires' => $context['expires'] ?? '',
        ];

        return match ($event) {
            'invoice.created' => $this->t('Hello :name, invoice #:id for :total :currency is ready.', $r, $user),
            'invoice.paid' => $this->t('Hello :name, we received your payment for invoice #:id. Thank you!', $r, $user),
            'invoice.overdue' => $this->t('Hello :name, invoice #:id is overdue. Please pay to avoid suspension.', $r, $user),
            'invoice.payment_failed' => $this->t('Hello :name, payment for invoice #:id failed (:reason). Try another card.', $r, $user),
            'invoice.manual_claimed' => $this->t('Hello :name, a manual payment claim needs review for invoice #:id (:total :currency).', $r, $user),
            'product.out_of_stock' => $this->t('Hello :name, :product just sold out. Restock it from the admin catalog.', $r, $user),
            'service.suspended' => $this->t('Hello :name, service #:service_id was suspended (invoice unpaid).', $r, $user),
            'service.expiring' => $this->t('Hello :name, service #:service_id expires on :date. Renew now!', $r, $user),
            'service.terminated' => $this->t('Hello :name, service #:service_id was terminated after the grace period.', $r, $user),
            'service.transfer_requested' => $this->t('Hello :name, :from_name offered you service #:service_id. Accept before :expires.', $r, $user),
            'service.transfer_completed' => $this->t('Hello :name, service #:service_id ownership changed from :from_name to :to_name.', $r, $user),
            'service.transfer_cancelled' => $this->t('Hello :name, the service #:service_id transfer offer from :from_name was cancelled.', $r, $user),
            'order.provisioned' => $this->t('Hello :name, your order #:order_id is provisioned and active.', $r, $user),
            'ticket.created' => $this->t('Hello :name, we received your ticket #:ticket_id and will reply soon.', $r, $user),
            'ticket.reply' => $this->t('Hello :name, support replied to your ticket #:ticket_id.', $r, $user),
            'ticket.reopened' => $this->t('Hello :name, ticket #:ticket_id was reopened by the customer.', $r, $user),
            'cancellation.requested' => $this->t('Hello :name, we received your cancellation request for service #:service_id.', $r, $user),
            'cancellation.decided' => $this->t('Hello :name, your cancellation request was :decision.', $r, $user),
            'cart.abandoned' => $this->t('Hello :name, you left :count item(s) in your cart.', $r, $user),
            'user.welcome' => $this->t('Welcome to Devliopay, :name!', $r, $user),
            'user.verify' => $this->t('Your Devliopay verification code is :code.', $r, $user),
            'wallet.credited' => $this->t('Hello :name, :amount was added to your wallet.', $r, $user),
            'referral.earned' => $this->t('Hello :name, you earned :amount referral credit!', $r, $user),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    protected function emailFor(string $event, User $user, array $context): ?DevliopayMail
    {
        $locale = $this->locale($user);
        $first = strtok($user->name, ' ') ?: $user->name;
        $hello = $this->t('Hi :name,', ['name' => $first], $user);
        $outro = $this->t('Need a hand? Reply to this email or open a ticket — a human will answer.', [], $user);

        return match ($event) {
            // Created-invoice mail links to the invoice page (no PDF
            // render on every issuance); the paid receipt carries the PDF.
            'invoice.created' => $this->invoiceMail($context['invoice'], $user,
                $this->t('Invoice #:id is ready', ['id' => $context['invoice']->id], $user), 'INVOICE'),

            'invoice.paid' => $this->invoiceMail($context['invoice'], $user,
                $this->t('Payment received — thank you!', [], $user), 'RECEIPT', attachPdf: true),

            'invoice.overdue' => $this->invoiceMail($context['invoice'], $user,
                $this->t('Invoice #:id is overdue', ['id' => $context['invoice']->id], $user), 'OVERDUE'),

            'invoice.payment_failed' => new DevliopayMail(
                subjectLine: $this->t('Payment failed for invoice #:id', ['id' => $context['invoice']->id], $user),
                title: $this->t('Your card was declined', [], $user),
                lines: [$this->t('The charge failed (:reason). Your invoice is still open — try another card or top up your wallet.', ['reason' => e($context['reason'] ?? '')], $user)],
                rows: [
                    [$this->t('Invoice', [], $user), '#'.$context['invoice']->id],
                    [$this->t('Total', [], $user), '<strong>'.$context['invoice']->total.' '.$context['invoice']->currency.'</strong>'],
                ],
                actionUrl: route('invoices.show', $context['invoice']),
                actionLabel: $this->t('Try again', [], $user),
                tag: 'FAILED',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'invoice.manual_claimed' => new DevliopayMail(
                subjectLine: $this->t('Manual payment claim to review — invoice #:id', ['id' => $context['invoice']->id], $user),
                title: $this->t('A customer says they paid', [], $user),
                lines: [$this->t(':name submitted a manual payment claim for invoice #:id. Check the transfer, then mark it paid from the invoice page.', ['name' => e($context['customer_name'] ?? $context['invoice']->user?->name ?? 'A customer'), 'id' => $context['invoice']->id], $user)],
                rows: [
                    [$this->t('Invoice', [], $user), '#'.$context['invoice']->id.' ('.$context['invoice']->displayNumber().')'],
                    [$this->t('Total', [], $user), '<strong>'.$context['invoice']->total.' '.$context['invoice']->currency.'</strong>'],
                    [$this->t('Reference', [], $user), e($context['reference'] ?? '') ?: '—'],
                ],
                actionUrl: route('admin.invoices.show', $context['invoice']),
                actionLabel: $this->t('Review invoice', [], $user),
                tag: 'MANUAL',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'product.out_of_stock' => new DevliopayMail(
                subjectLine: $this->t(':product is out of stock', ['product' => ($context['product'] ?? null)?->name() ?? ''], $user),
                title: $this->t('A plan just sold out', [], $user),
                lines: [$this->t(':product has no stock left and customers can no longer order it. Restock from the admin catalog.', ['product' => e(($context['product'] ?? null)?->name() ?? '')], $user)],
                rows: [
                    [$this->t('Product', [], $user), e(($context['product'] ?? null)?->name() ?? '')],
                    [$this->t('Stock', [], $user), '0'],
                ],
                actionUrl: route('admin.products.index'),
                actionLabel: $this->t('Open catalog', [], $user),
                tag: 'STOCK',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'order.provisioned' => new DevliopayMail(
                subjectLine: $this->t('Your servers are live! (Order #:id)', ['id' => $context['order']->id], $user),
                title: $this->t('Your servers are live!', [], $user),
                lines: [$this->t('Payment confirmed and provisioning finished. Your services are listed below — open each one to manage, renew, or upgrade it.', [], $user)],
                rows: [
                    [$this->t('Order', [], $user), '#'.$context['order']->id],
                    [$this->t('Total paid', [], $user), $context['order']->total.' '.$context['order']->currency],
                ],
                actionUrl: route('dashboard'),
                actionLabel: $this->t('Go to dashboard', [], $user),
                tag: 'ORDER',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'service.suspended' => new DevliopayMail(
                subjectLine: $this->t('Service #:id suspended', ['id' => $context['service']->id], $user),
                title: $this->t('Service suspended — files are safe', [], $user),
                lines: [$this->t('Service #:id was suspended for non-payment. Nothing is deleted: pay any open invoice and it resumes instantly.', ['id' => $context['service']->id], $user)],
                rows: [[$this->t('Service', [], $user), '#'.$context['service']->id]],
                actionUrl: route('invoices.index'),
                actionLabel: $this->t('Pay now', [], $user),
                tag: 'SUSPENDED',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'service.expiring' => new DevliopayMail(
                subjectLine: $this->t('Service #:id expires :date', ['id' => $context['service']->id, 'date' => $context['service']->expires_at?->format('Y-m-d') ?? ''], $user),
                title: $this->t('Expiring soon — renew in one click', [], $user),
                lines: [$this->t('Service #:id expires on :date. Renew now and the time is added on top — you never lose days.', ['id' => $context['service']->id, 'date' => $context['service']->expires_at?->format('Y-m-d') ?? ''], $user)],
                actionUrl: route('services.show', $context['service']),
                actionLabel: $this->t('Renew now', [], $user),
                tag: 'RENEWAL',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'service.terminated' => new DevliopayMail(
                subjectLine: $this->t('Service #:id terminated', ['id' => $context['service']->id], $user),
                title: $this->t('Service terminated', [], $user),
                lines: [$this->t('Service #:id was terminated after the grace period ended. Order a fresh plan anytime from the shop.', ['id' => $context['service']->id], $user)],
                actionUrl: route('shop.index'),
                actionLabel: $this->t('Browse plans', [], $user),
                tag: 'TERMINATED',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'service.transfer_requested' => new DevliopayMail(
                subjectLine: $this->t('Service #:id transfer offer', ['id' => $context['service']->id], $user),
                title: $this->t('Someone offered you a service', [], $user),
                lines: [$this->t(':from offered you service #:id. Accept the transfer before :expires to take ownership.', ['from' => e($context['from_name']), 'id' => $context['service']->id, 'expires' => e($context['expires'])], $user)],
                actionUrl: $context['accept_url'],
                actionLabel: $this->t('Review transfer', [], $user),
                tag: 'TRANSFER',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'service.transfer_completed' => new DevliopayMail(
                subjectLine: $this->t('Service #:id transferred', ['id' => $context['service']->id], $user),
                title: $this->t('Service transferred', [], $user),
                lines: [$this->t('Service #:id ownership moved from :from to :to.', ['id' => $context['service']->id, 'from' => e($context['from_name']), 'to' => e($context['to_name'])], $user)],
                actionUrl: route('services.show', $context['service']),
                actionLabel: $this->t('View service', [], $user),
                tag: 'TRANSFER',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'service.transfer_cancelled' => new DevliopayMail(
                subjectLine: $this->t('Service #:id transfer cancelled', ['id' => $context['service']->id], $user),
                title: $this->t('Transfer cancelled', [], $user),
                lines: [$this->t('The transfer offer for service #:id from :from was cancelled by the sender.', ['id' => $context['service']->id, 'from' => e($context['from_name'])], $user)],
                tag: 'TRANSFER',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'ticket.created' => new DevliopayMail(
                subjectLine: $this->t('Ticket #:id received', ['id' => $context['ticket']->id], $user),
                title: $this->t('We got your ticket', [], $user),
                lines: [$this->t('Ticket #:id (":subject") is in the queue. We usually reply within a few hours.', ['id' => $context['ticket']->id, 'subject' => e($context['ticket']->subject)], $user)],
                actionUrl: ! empty($context['admin']) ? route('admin.tickets.show', $context['ticket']) : route('tickets.show', $context['ticket']),
                actionLabel: $this->t('View ticket', [], $user),
                tag: 'SUPPORT',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'ticket.reply' => new DevliopayMail(
                subjectLine: $this->t('New reply on ticket #:id', ['id' => $context['ticket']->id], $user),
                title: $this->t('Support replied', [], $user),
                lines: [$this->t('There is a new reply on ticket #:id (":subject").', ['id' => $context['ticket']->id, 'subject' => e($context['ticket']->subject)], $user)],
                actionUrl: ! empty($context['admin']) ? route('admin.tickets.show', $context['ticket']) : route('tickets.show', $context['ticket']),
                actionLabel: $this->t('Read reply', [], $user),
                tag: 'SUPPORT',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'ticket.reopened' => new DevliopayMail(
                subjectLine: $this->t('Ticket #:id reopened', ['id' => $context['ticket']->id], $user),
                title: $this->t('Ticket reopened', [], $user),
                lines: [$this->t('Ticket #:id (":subject") was reopened by the customer.', ['id' => $context['ticket']->id, 'subject' => e($context['ticket']->subject)], $user)],
                actionUrl: ! empty($context['admin']) ? route('admin.tickets.show', $context['ticket']) : route('tickets.show', $context['ticket']),
                actionLabel: $this->t('View ticket', [], $user),
                tag: 'SUPPORT',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'cancellation.requested' => new DevliopayMail(
                subjectLine: $this->t('Cancellation request received', [], $user),
                title: $this->t('We got your request', [], $user),
                lines: [$this->t('Service #:id stays online until we confirm. We usually decide within a day.', ['id' => $context['service']->id], $user)],
                actionUrl: route('services.show', $context['service']),
                actionLabel: $this->t('View service', [], $user),
                tag: 'CANCEL',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'cancellation.decided' => new DevliopayMail(
                subjectLine: $this->t('Cancellation :decision', ['decision' => $context['decision']], $user),
                title: $context['decision'] === 'approved'
                    ? $this->t('Cancellation approved', [], $user)
                    : $this->t('Cancellation rejected — service stays on', [], $user),
                lines: [$this->t('Service #:id: your request was :decision.', ['id' => $context['service']->id, 'decision' => e($context['decision'])], $user)],
                actionUrl: route('services.show', $context['service']),
                actionLabel: $this->t('View service', [], $user),
                tag: 'CANCEL',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'cart.abandoned' => new DevliopayMail(
                subjectLine: $this->t('You left something in your cart', [], $user),
                title: $this->t('Still thinking it over?', [], $user),
                lines: [$this->t('You have :n item(s) waiting in your cart. Plans can sell out — checkout takes a minute.', ['n' => $context['count']], $user)],
                actionUrl: route('cart.index'),
                actionLabel: $this->t('Back to cart', [], $user),
                tag: 'CART',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'user.welcome' => new DevliopayMail(
                subjectLine: $this->t('Welcome to :site!', ['site' => Setting::get('site.name', 'Devliopay')], $user),
                title: $this->t('Welcome aboard, :name!', ['name' => $first], $user),
                lines: [$this->t('Your account is ready. Pick a plan and your game server provisions itself in about two minutes.', [], $user)],
                rows: [
                    [$this->t('Referral link', [], $user), e(route('register', ['ref' => $user->referral_code]))],
                ],
                actionUrl: route('shop.index'),
                actionLabel: $this->t('Browse plans', [], $user),
                tag: 'WELCOME',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'user.verify' => new DevliopayMail(
                subjectLine: $this->t('Your verification code: :code', ['code' => $context['code']], $user),
                title: $this->t('Confirm it is really you', [], $user),
                lines: [$this->t('Enter this code to activate your account. It expires in 15 minutes — nobody from our team will ever ask you for it.', [], $user)],
                rows: [
                    [$this->t('Verification code', [], $user), '<strong style="font-size:22px;letter-spacing:6px">'.e($context['code']).'</strong>'],
                ],
                tag: 'VERIFY',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'wallet.credited' => new DevliopayMail(
                subjectLine: $this->t(':amount added to your wallet', ['amount' => $context['amount']], $user),
                title: $this->t('Wallet topped up', [], $user),
                lines: [$this->t(':amount was credited. New balance: :balance.', ['amount' => $context['amount'], 'balance' => $context['balance'] ?? $user->fresh()->balance], $user)],
                actionUrl: route('wallet.index'),
                actionLabel: $this->t('Open wallet', [], $user),
                tag: 'WALLET',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'referral.earned' => new DevliopayMail(
                subjectLine: $this->t('You earned :amount referral credit!', ['amount' => $context['amount']], $user),
                title: $this->t('A friend ordered — you earned credit', [], $user),
                lines: [$this->t(':amount referral reward landed in your wallet. Keep sharing your link!', ['amount' => $context['amount']], $user)],
                actionUrl: route('wallet.index'),
                actionLabel: $this->t('Open wallet', [], $user),
                tag: 'REFERRAL',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            default => null,
        };
    }

    protected function invoiceMail(mixed $invoice, User $user, string $title, string $tag, bool $attachPdf = false): DevliopayMail
    {
        $mail = new DevliopayMail(
            subjectLine: $title.' — '.$invoice->total.' '.$invoice->currency,
            title: $title,
            greeting: $this->t('Hi :name,', ['name' => e(strtok($user->name, ' ') ?: $user->name)], $user),
            lines: [$this->t('Invoice #:id (:type) — due :date.', ['id' => $invoice->id, 'type' => $invoice->type, 'date' => $invoice->due_date?->format('Y-m-d') ?? '—'], $user)],
            rows: [
                [$this->t('Subtotal', [], $user), $invoice->subtotal],
                [$this->t('Total', [], $user), '<strong>'.$invoice->total.' '.$invoice->currency.'</strong>'],
                [$this->t('Status', [], $user), $invoice->status],
            ],
            actionUrl: route('invoices.show', $invoice),
            actionLabel: $invoice->isPayable() ? $this->t('Pay now', [], $user) : $this->t('View invoice', [], $user),
            outro: $this->t('Need a hand? Reply to this email or open a ticket — a human will answer.', [], $user),
            tag: $tag,
            mailLocale: $this->locale($user),
        );

        if ($attachPdf && $invoice instanceof Invoice) {
            try {
                $pdf = app(InvoicePdfService::class);
                $mail->attachPdf($pdf->render($invoice), $pdf->filename($invoice));
            } catch (\Throwable $e) {
                // The email must still go out (without the attachment)
                // if PDF rendering fails for any reason.
                Log::warning('Invoice PDF attachment failed', ['invoice' => $invoice->id, 'error' => $e->getMessage()]);
            }
        }

        return $mail;
    }
}
