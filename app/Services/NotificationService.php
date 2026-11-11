<?php

namespace App\Services;

use App\Mail\DevliopayMail;
use App\Models\NotificationPreference;
use App\Models\NotificationTemplate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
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
    public function send(string $event, ?User $user, array $context = []): void
    {
        try {
            $template = NotificationTemplate::query()->where('event', $event)->first();

            // Disabled template = silence on every channel.
            if ($template && ! $template->active) {
                return;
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
                return;
            }

            if ($mailAllowed && $user?->email) {
                if ($mail = $this->emailFor($event, $user, $context)) {
                    $this->applyTemplate($mail, $template, $event, $user, $context);
                    Mail::to($user->email)->send($mail);
                }
            }

            if ($message === null) {
                return;
            }

            if ($webhook = Setting::get('notify.discord_webhook')) {
                Http::timeout(10)->post($webhook, ['content' => $message]);
            }

            $bot = Setting::get('notify.telegram_bot_token');
            $chat = Setting::get('notify.telegram_chat_id');

            if ($bot && $chat) {
                Http::timeout(10)->post("https://api.telegram.org/bot{$bot}/sendMessage", [
                    'chat_id' => $chat,
                    'text' => $message,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Notification failed', ['event' => $event, 'error' => $e->getMessage()]);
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
            'decision' => (string) e($context['decision'] ?? ''),
            'count' => (string) ($context['count'] ?? ''),
            'reason' => (string) e($context['reason'] ?? ''),
        ];
    }

    protected function locale(?User $user): string
    {
        $locale = $user?->lang ?? app()->getLocale();

        return in_array($locale, ['ar', 'en'], true) ? $locale : 'en';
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
        $name = $user?->name ?? 'customer';

        return match ($event) {
            'invoice.created' => "Hello {$name}, invoice #{$invoice->id} for {$invoice->total} {$invoice->currency} is ready.",
            'invoice.paid' => "Hello {$name}, we received your payment for invoice #{$invoice->id}. Thank you!",
            'invoice.overdue' => "Hello {$name}, invoice #{$invoice->id} is overdue. Please pay to avoid suspension.",
            'invoice.payment_failed' => "Hello {$name}, payment for invoice #{$invoice->id} failed ({$context['reason']}). Try another card.",
            'service.suspended' => "Hello {$name}, service #{$context['service']->id} was suspended (invoice unpaid).",
            'service.expiring' => "Hello {$name}, service #{$context['service']->id} expires on {$context['service']->expires_at}. Renew now!",
            'service.terminated' => "Hello {$name}, service #{$context['service']->id} was terminated after the grace period.",
            'order.provisioned' => "Hello {$name}, your order #{$context['order']->id} is provisioned and active.",
            'ticket.created' => "Hello {$name}, we received your ticket #{$context['ticket']->id} and will reply soon.",
            'ticket.reply' => "Hello {$name}, support replied to your ticket #{$context['ticket']->id}.",            'cancellation.requested' => "Hello {$name}, we received your cancellation request for service #{$context['service']->id}.",
            'cancellation.decided' => "Hello {$name}, your cancellation request was {$context['decision']}.",
            'cart.abandoned' => "Hello {$name}, you left {$context['count']} item(s) in your cart.",
            'user.welcome' => "Welcome to Devliopay, {$name}!",
            'user.verify' => "Your Devliopay verification code is {$context['code']}.",
            'wallet.credited' => "Hello {$name}, {$context['amount']} was added to your wallet.",
            'referral.earned' => "Hello {$name}, you earned {$context['amount']} referral credit!",
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    protected function emailFor(string $event, User $user, array $context): ?DevliopayMail
    {
        $locale = $this->locale($user);
        $first = e(strtok($user->name, ' ') ?: $user->name);
        $hello = $this->t('Hi :name,', ['name' => $first], $user);
        $outro = $this->t('Need a hand? Reply to this email or open a ticket — a human will answer.', [], $user);

        return match ($event) {
            'invoice.created' => $this->invoiceMail($context['invoice'], $user,
                $this->t('Invoice #:id is ready', ['id' => $context['invoice']->id], $user), 'INVOICE'),

            'invoice.paid' => $this->invoiceMail($context['invoice'], $user,
                $this->t('Payment received — thank you!', [], $user), 'RECEIPT'),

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
                subjectLine: $this->t('Cancellation :decision', ['decision' => e($context['decision'])], $user),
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
                subjectLine: $this->t('Welcome to :site!', ['site' => e(Setting::get('site.name', 'Devliopay'))], $user),
                title: $this->t('Welcome aboard, :name!', ['name' => $first], $user),
                lines: [$this->t('Your account is ready. Pick a plan and your game server provisions itself in about two minutes.', [], $user)],
                rows: [
                    [$this->t('Referral link', [], $user), route('register', ['ref' => $user->referral_code])],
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
                    [$this->t('Verification code', [], $user), '<strong style="font-size:22px;letter-spacing:6px">'.$context['code'].'</strong>'],
                ],
                tag: 'VERIFY',
                greeting: $hello,
                mailLocale: $locale,
                outro: $outro,
            ),

            'wallet.credited' => new DevliopayMail(
                subjectLine: $this->t(':amount added to your wallet', ['amount' => $context['amount']], $user),
                title: $this->t('Wallet topped up', [], $user),
                lines: [$this->t(':amount was credited. New balance: :balance.', ['amount' => $context['amount'], 'balance' => $user->fresh()->balance], $user)],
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

    protected function invoiceMail(mixed $invoice, User $user, string $title, string $tag): DevliopayMail
    {
        return new DevliopayMail(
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
    }
}
