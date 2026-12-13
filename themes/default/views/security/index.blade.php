@extends('account')

@section('title', __('Security'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Security') }}</div>
            <h1>{{ __('Locks on every door.') }}</h1>
            <p class="sub">{{ __('Two-factor authentication, active sessions and recent sign-ins.') }}</p>
        </div>
    </div>

    <div class="grid-2">
        <div class="card" data-reveal>
            <div class="card-head">
                <h2>{{ __('Two-factor authentication') }}</h2>
                @if($user->hasTwoFactor())
                    <span class="pill ok">{{ __('Enabled') }}</span>
                @else
                    <span class="pill">{{ __('Off') }}</span>
                @endif
            </div>
            @if($user->hasTwoFactor())
                <p class="mut small">{{ __('Your account asks for a code from your authenticator app after the password.') }}</p>
                <form method="POST" action="{{ route('two-factor.disable') }}" data-submit-loading>
                    @csrf
                    <div class="field">
                        <label class="lbl" for="2fa-pass">{{ __('Confirm with your password to disable') }}</label>
                        <div class="in-wrap has-action">
                            <input id="2fa-pass" class="in" type="password" name="password" required autocomplete="current-password">
                            <button class="in-action" type="button" data-pw-toggle="2fa-pass" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                        </div>
                    </div>
                    <button class="btn danger" type="submit">{{ __('Disable 2FA') }}</button>
                </form>
            @else
                <p class="mut small">{{ __('Off. Turn it on and logging in needs your authenticator app too.') }}</p>
                <ul class="check-list" style="margin-bottom:16px">
                    <li>@include('partials.icon', ['name' => 'shield']) {{ __('Blocks password-only account takeover') }}</li>
                    <li>@include('partials.icon', ['name' => 'key']) {{ __('Recovery codes included') }}</li>
                </ul>
                <a class="btn" href="{{ route('two-factor.setup') }}">{{ __('Enable 2FA') }}</a>
            @endif
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('This session') }}</h2></div>
            <dl class="kvlist">
            <div class="kv"><dt>{{ __('IP address') }}</dt><dd class="mono">{{ request()->ip() }}</dd></div>
            <div class="kv"><dt>{{ __('Language') }}</dt><dd class="mono">{{ $user->lang }}</dd></div>
            <div class="kv"><dt>{{ __('Email verified') }}</dt><dd>{{ $user->isVerified() ? __('Yes') : __('No') }}</dd></div>
            </dl>
            <div class="faint tiny mt-16">{{ __('If you see activity you do not recognise, change your password and contact support.') }}</div>
            <form method="POST" action="{{ route('security.logout-all') }}" data-confirm="{{ __('Sign out of all other sessions and revoke all API tokens?') }}" style="margin-top:16px">
                @csrf
                <button class="btn danger block" type="submit">{{ __('Sign out everywhere else') }}</button>
            </form>
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('Email address') }}</h2></div>
            <p class="mut small">{{ __('Changing your email signs you out everywhere and requires confirming the new address with a code.') }}</p>
            <dl class="kvlist">
                <div class="kv"><dt>{{ __('Current email') }}</dt><dd class="mono">{{ $user->email }}</dd></div>
            </dl>
            <form method="POST" action="{{ route('security.email.update') }}" data-submit-loading>
                @csrf
                <div class="field">
                    <label class="lbl" for="sec-new-email">{{ __('New email') }}</label>
                    <div class="in-wrap">
                        @include('partials.icon', ['name' => 'mail'])
                        <input id="sec-new-email" class="in" type="email" name="email" required autocomplete="email">
                    </div>
                </div>
                <div class="field">
                    <label class="lbl" for="sec-email-pass">{{ __('Confirm with your password') }}</label>
                    <div class="in-wrap has-action">
                        <input id="sec-email-pass" class="in" type="password" name="current_password" required autocomplete="current-password">
                        <button class="in-action" type="button" data-pw-toggle="sec-email-pass" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                    </div>
                </div>
                <button class="btn" type="submit">{{ __('Change email') }}</button>
            </form>
        </div>

        <div class="card" data-reveal style="grid-column:1/-1">
            <div class="card-head">
                <h3>{{ __('Active sessions') }}</h3>
                <span class="faint tiny">{{ $sessions->count() }}</span>
            </div>
            @if($sessions->count())
                @foreach($sessions as $sess)
                    <div class="list-row" style="padding:11px 0">
                        <span class="eico faint">@include('partials.icon', ['name' => 'monitor'])</span>
                        <div class="lr-main">
                            <div class="lr-title mono" style="font-size:.88rem">{{ $sess->ip_address ?? '—' }} @if($sess->id === session()->getId())<span class="pill ok">{{ __('This device') }}</span>@endif</div>
                            <div class="lr-sub">{{ \Illuminate\Support\Str::limit($sess->user_agent ?? '—', 70) }} · {{ __('Last activity') }} {{ \Illuminate\Support\Carbon::createFromTimestamp($sess->last_activity)->format('Y-m-d H:i') }}</div>
                        </div>
                        @if($sess->id !== session()->getId())
                            <form method="POST" action="{{ route('security.sessions.revoke', $sess->id) }}" data-confirm="{{ __('Revoke this session?') }}" data-submit-loading>@csrf
                                <button class="btn danger sm" type="submit">{{ __('Revoke') }}</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            @else
                <p class="mut small" style="margin:0">{{ __('No active sessions recorded.') }}</p>
            @endif
        </div>

        <div class="card" data-reveal style="grid-column:1/-1">
            <div class="card-head">
                <h3>{{ __('Recent logins') }}</h3>
                <span class="faint tiny">{{ $logins->count() }}</span>
            </div>
            @if($logins->count())
                @foreach($logins as $login)
                    <div class="list-row" style="padding:11px 0">
                        <span class="eico faint">@include('partials.icon', ['name' => 'monitor'])</span>
                        <div class="lr-main">
                            <div class="lr-title mono" style="font-size:.88rem">{{ $login->ip }}</div>
                            <div class="lr-sub">{{ \Illuminate\Support\Str::limit($login->user_agent ?? '—', 70) }}</div>
                        </div>
                        <span class="faint tiny mono">{{ $login->created_at->format('Y-m-d H:i') }}</span>
                    </div>
                @endforeach
            @else
                <p class="mut small" style="margin:0">{{ __('No logins recorded yet.') }}</p>
            @endif
        </div>
    </div>
</section>
@endsection
