@extends('layout')

@section('title', __('Login'))

@section('content')
<div class="authwrap">
    <aside class="authside">
        <div class="kicker">{{ __('Welcome back') }}</div>
        <div class="big">{{ __('Your servers kept running while you were gone.') }}</div>
        <p class="mut">{{ __('Check invoices, renew plans, and talk to support — all in one place.') }}</p>
        <ul class="check-list" style="margin-top:18px">
            <li>@include('partials.icon', ['name' => 'server']) {{ __('Every service, one dashboard') }}</li>
            <li>@include('partials.icon', ['name' => 'card']) {{ __('Invoices and receipts in seconds') }}</li>
            <li>@include('partials.icon', ['name' => 'ticket']) {{ __('Human support when it matters') }}</li>
        </ul>
        <div class="console" style="margin-top:26px" aria-hidden="true">
            <div class="console-body"><span class="g">✓</span> node-02 <span class="mut">online · 37 {{ __('servers') }}</span>
<span class="g">✓</span> node-03 <span class="mut">online · 41 {{ __('servers') }}</span></div>
            <div class="console-foot"><span class="led ok"></span>{{ __('All systems nominal.') }}</div>
        </div>
    </aside>

    <div class="authform">
        <h1>{{ __('Login') }}</h1>
        <p class="auth-sub">{{ __('Back to your fleet.') }}</p>
        <form method="POST" action="{{ route('login') }}" data-submit-loading>
            @csrf
            <div class="field">
                <label class="lbl" for="login-email">{{ __('Email') }}</label>
                <div class="in-wrap">
                    @include('partials.icon', ['name' => 'mail'])
                    <input id="login-email" class="in" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus>
                </div>
            </div>
            <div class="field">
                <div class="between" style="margin-bottom:7px">
                    <label class="lbl" for="login-password" style="margin:0">{{ __('Password') }}</label>
                    <a class="tiny" href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a>
                </div>
                <div class="in-wrap has-action">
                    <input id="login-password" class="in" type="password" name="password" required autocomplete="current-password">
                    <button class="in-action" type="button" data-pw-toggle="login-password" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                </div>
            </div>
            <label class="check"><input type="checkbox" name="remember" value="1"> <span class="keep">{{ __('Remember me') }}</span></label>
            <button class="btn block lg" type="submit">{{ __('Login') }}</button>
        </form>
        @if($socialProviders = app(\App\Services\SocialLoginService::class)->enabledProviders())
            <div style="margin-top:16px;display:grid;gap:10px">
                @foreach($socialProviders as $socialProvider)
                    <a class="btn ghost block" href="{{ route('social.redirect', $socialProvider) }}">{{ __('Continue with :provider', ['provider' => ucfirst($socialProvider)]) }}</a>
                @endforeach
            </div>
        @endif
        <p class="auth-alt">{{ __('No account?') }} <a href="{{ route('register') }}">{{ __('Register') }}</a></p>
    </div>
</div>
@endsection
