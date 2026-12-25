@extends('layout')

@section('title', __('Register'))

@section('content')
<div class="authwrap">
    <aside class="authside">
        <div class="kicker">{{ __('Join us') }}</div>
        <div class="big">{{ __('A server of your own, two minutes from now.') }}</div>
        <ul class="check-list" style="margin-top:18px">
            <li>@include('partials.icon', ['name' => 'check-circle']) {{ __('Instant provisioning') }}</li>
            <li>@include('partials.icon', ['name' => 'check-circle']) {{ __('Pay daily, weekly, or yearly') }}</li>
            <li>@include('partials.icon', ['name' => 'check-circle']) {{ __('Cancel-safe grace period') }}</li>
        </ul>
        <div class="console" style="margin-top:26px" aria-hidden="true">
            <div class="console-body"><span class="g">$</span> devliopay register --plan survival
<span class="g">✓</span> {{ __('account ready') }}
<span class="y">→</span> {{ __('pick your plan') }}</div>
            <div class="console-foot"><span class="led ok"></span>{{ __('No credit card required to look around.') }}</div>
        </div>
    </aside>

    <div class="authform">
        <h1>{{ __('Register') }}</h1>
        <p class="auth-sub">{{ __('Sixty seconds, then the shop is yours.') }}</p>
        <form method="POST" action="{{ route('register') }}" data-submit-loading>
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label class="lbl" for="reg-first">{{ __('First name') }}</label>
                    <input id="reg-first" class="in" type="text" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name">
                </div>
                <div class="field">
                    <label class="lbl" for="reg-last">{{ __('Last name') }}</label>
                    <input id="reg-last" class="in" type="text" name="last_name" value="{{ old('last_name') }}" required autocomplete="family-name">
                </div>
            </div>
            <div class="field">
                <label class="lbl" for="reg-email">{{ __('Email') }}</label>
                <div class="in-wrap">
                    @include('partials.icon', ['name' => 'mail'])
                    <input id="reg-email" class="in" type="email" name="email" value="{{ old('email') }}" required autocomplete="email">
                </div>
            </div>
            <div class="field">
                <label class="lbl" for="reg-country">{{ __('Country') }}</label>
                <select id="reg-country" class="in" name="country">
                    <option value="">— {{ __('Select') }} —</option>
                    @foreach(config('devliopay.countries', []) as $code => $name)
                        <option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label class="lbl" for="reg-password">{{ __('Password') }}</label>
                <div class="in-wrap has-action">
                    <input id="reg-password" class="in" type="password" name="password" required autocomplete="new-password" minlength="8">
                    <button class="in-action" type="button" data-pw-toggle="reg-password" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                </div>
                <div class="help">{{ __('At least 8 characters.') }}</div>
            </div>
            <div class="field">
                <label class="lbl" for="reg-password2">{{ __('Confirm password') }}</label>
                <div class="in-wrap has-action">
                    <input id="reg-password2" class="in" type="password" name="password_confirmation" required autocomplete="new-password">
                    <button class="in-action" type="button" data-pw-toggle="reg-password2" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                </div>
            </div>
            @if($turnstileKey = \App\Models\Setting::get('site.turnstile_site_key'))
                <div class="cf-turnstile" data-sitekey="{{ $turnstileKey }}"></div>
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            @endif
            <button class="btn block lg" type="submit">{{ __('Register') }}</button>
        </form>
        @if($socialProviders = app(\App\Services\SocialLoginService::class)->enabledProviders())
            <div style="margin-top:16px;display:grid;gap:10px">
                @foreach($socialProviders as $socialProvider)
                    <a class="btn ghost block" href="{{ route('social.redirect', $socialProvider) }}">{{ __('Continue with :provider', ['provider' => ucfirst($socialProvider)]) }}</a>
                @endforeach
            </div>
        @endif
        <p class="auth-alt">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Login') }}</a></p>
    </div>
</div>
@endsection
