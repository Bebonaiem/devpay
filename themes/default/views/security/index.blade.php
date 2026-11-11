@extends('account')

@section('title', __('Security'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Security') }}</div>
    <h1>{{ __('Locks on every door.') }}</h1>

    <div class="dash">
        <div class="w big" data-reveal>
            <div class="kicker">{{ __('Two-factor authentication') }}</div>
            @if($user->hasTwoFactor())
                <p><span class="led ok"></span>{{ __('Enabled — your account asks for a code after the password.') }}</p>
                <form method="POST" action="{{ route('two-factor.disable') }}">@csrf
                    <div class="field"><label class="lbl">{{ __('Confirm with your password to disable') }}</label><input class="in" type="password" name="password" required></div>
                    <button class="btn danger" type="submit">{{ __('Disable 2FA') }}</button>
                </form>
            @else
                <p class="mut">{{ __('Off. Turn it on and logging in needs your authenticator app too.') }}</p>
                <a class="btn" href="{{ route('two-factor.setup') }}">{{ __('Enable 2FA') }}</a>
            @endif
        </div>
        <div class="w" data-reveal>
            <div class="kicker">{{ __('This session') }}</div>
            <div class="svc"><div class="grow"><div class="nm" style="font-size:.9rem">{{ request()->ip() }}</div><div class="sub">{{ __('current IP') }}</div></div></div>
            <div class="svc"><div class="grow"><div class="nm" style="font-size:.9rem">{{ $user->lang }}</div><div class="sub">{{ __('language') }}</div></div></div>
        </div>
        <div class="w full" data-reveal>
            <div class="kicker">{{ __('Recent logins') }}</div>
            <table class="tbl">
                <thead><tr><th>{{ __('IP') }}</th><th>{{ __('Device') }}</th><th>{{ __('When') }}</th></tr></thead>
                <tbody>
                @forelse($logins as $login)
                    <tr>
                        <td data-th="{{ __('IP') }}" class="mono">{{ $login->ip }}</td>
                        <td data-th="{{ __('Device') }}" class="mut" style="font-size:.82rem">{{ \Illuminate\Support\Str::limit($login->user_agent ?? '', 60) }}</td>
                        <td data-th="{{ __('When') }}" class="mono">{{ $login->created_at->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" style="text-align:center;padding:26px;color:var(--dim)">{{ __('No logins recorded yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection
