@extends('account')

@section('title', __('Notifications'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Notifications') }}</div>
            <h1>{{ __('What should we tell you?') }}</h1>
            <p class="sub">{{ __('Check your inbox, connect Discord or Telegram alerts, and switch off any event you do not want.') }}</p>
        </div>
    </div>

    <div class="card" id="inbox" data-reveal style="margin-bottom:22px">
        <div class="card-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <h2>{{ __('Inbox') }} @if($unreadCount > 0)<span class="badge pending">{{ $unreadCount }} {{ __('unread') }}</span>@endif</h2>
            @if($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button class="btn ghost sm" type="submit">{{ __('Mark all read') }}</button>
                </form>
            @endif
        </div>
        @forelse($inbox as $n)
            <div class="list-row" style="{{ $n->isUnread() ? 'background:rgba(245,165,36,.06);border-radius:10px;padding:10px 12px' : '' }}">
                <span class="led {{ $n->isUnread() ? 'ok' : 'off' }}"></span>
                <div class="lr-main">
                    <div class="lr-title" style="font-size:.92rem">{{ $n->title }}</div>
                    <div class="lr-sub mono">{{ $n->event }} · {{ $n->created_at?->format('Y-m-d H:i') }}</div>
                </div>
                <div class="row-flex" style="gap:6px">
                    @if($n->url)
                        <a class="btn ghost sm" href="{{ $n->url }}">{{ __('Open') }}</a>
                    @endif
                    @if($n->isUnread())
                        <form method="POST" action="{{ route('notifications.read', $n) }}">@csrf<button class="btn dark sm" type="submit">{{ __('Mark read') }}</button></form>
                    @endif
                </div>
            </div>
        @empty
            <p class="mut small" style="margin:0">{{ __('No notifications yet.') }}</p>
        @endforelse
        @if($inbox->hasPages())
            <div class="mt-16">{{ $inbox->links() }}</div>
        @endif
    </div>

    <div class="card" data-reveal style="margin-bottom:22px">
        <div class="card-head"><h2>{{ __('Personal Discord & Telegram alerts') }}</h2></div>
        <p class="mut small" style="margin:0 0 14px">{{ __('Receive instant renewal, invoice, ticket, and server alerts directly in your own Discord channel or Telegram chat.') }}</p>
        <form method="POST" action="{{ route('notifications.channels') }}" data-submit-loading>
            @csrf
            <div class="grid-2">
                <div class="field">
                    <label class="lbl" for="n-discord-url">{{ __('Your Discord webhook URL') }}</label>
                    <input class="in mono" id="n-discord-url" type="url" name="discord_webhook_url" value="{{ old('discord_webhook_url', auth()->user()->discord_webhook_url) }}" placeholder="https://discord.com/api/webhooks/…">
                    <label class="switch compact mt-8">
                        <input type="checkbox" name="discord_alerts_enabled" value="1" @checked(old('discord_alerts_enabled', auth()->user()->discord_alerts_enabled))>
                        <span class="sw-text"><strong>{{ __('Enable Discord alerts') }}</strong></span>
                    </label>
                </div>
                <div class="field">
                    <label class="lbl" for="n-telegram-id">{{ __('Your Telegram chat ID') }}</label>
                    <input class="in mono" id="n-telegram-id" type="text" name="telegram_chat_id" value="{{ old('telegram_chat_id', auth()->user()->telegram_chat_id) }}" placeholder="123456789">
                    <label class="switch compact mt-8">
                        <input type="checkbox" name="telegram_alerts_enabled" value="1" @checked(old('telegram_alerts_enabled', auth()->user()->telegram_alerts_enabled))>
                        <span class="sw-text"><strong>{{ __('Enable Telegram alerts') }}</strong></span>
                    </label>
                    @unless($telegramAvailable)
                        <p class="help">{{ __('Site Telegram bot is not configured yet by the administrator.') }}</p>
                    @endunless
                </div>
            </div>
            <button class="btn dark sm mt-8" type="submit">{{ __('Save chat alerts') }}</button>
        </form>
    </div>

    <form method="POST" action="{{ route('notifications.update') }}" data-submit-loading>
        @csrf
        <div class="card" style="padding:4px 20px" data-reveal>
            @foreach($templates as $i => $t)
                @php($pref = $prefs->get($t->event))
                <div class="pref-row">
                    <div class="grow">
                        <div class="lr-title">{{ $t->name }}</div>
                        <div class="lr-sub mono">{{ $t->event }}</div>
                    </div>
                    <input type="hidden" name="prefs[{{ $i }}][event]" value="{{ $t->event }}">
                    <label class="switch compact">
                        <input type="checkbox" name="prefs[{{ $i }}][mail]" value="1" @checked(old("prefs.{$i}.mail", $pref?->mail_enabled ?? true))>
                        <span class="sw-text"><strong>{{ __('Email') }}</strong></span>
                    </label>
                    <label class="switch compact">
                        <input type="checkbox" name="prefs[{{ $i }}][channels]" value="1" @checked(old("prefs.{$i}.channels", $pref?->channels_enabled ?? true))>
                        <span class="sw-text"><strong>{{ __('Discord / Telegram') }}</strong></span>
                    </label>
                </div>
            @endforeach
        </div>
        <button class="btn mt-16" type="submit">{{ __('Save preferences') }}</button>
    </form>
</section>
@endsection
