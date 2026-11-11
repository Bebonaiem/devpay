@extends('layout')

@section('title', __('Register'))

@section('content')
<div class="authwrap">
    <div class="authside">
        <div class="kicker">{{ __('Join us') }}</div>
        <div class="big">{{ __('A server of your own, two minutes from now.') }}</div>
        <div class="tick"><b>✓</b> {{ __('Instant provisioning') }}</div>
        <div class="tick"><b>✓</b> {{ __('Pay daily, weekly, or yearly') }}</div>
        <div class="tick"><b>✓</b> {{ __('Cancel-safe grace period') }}</div>
        <div class="console" style="margin-top:22px" aria-hidden="true">
            <div class="console-body"><span class="g">$</span> devliopay register --plan survival
<span class="g">✓</span> {{ __('account ready') }}</div>
        </div>
    </div>
    <div class="authform">
        <h1>{{ __('Register') }}</h1>
        <p class="mut" style="font-size:.9rem">{{ __('Sixty seconds, then the shop is yours.') }}</p>
        <form method="POST" action="{{ route('register') }}" style="margin-top:16px">
            @csrf
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div class="field"><label class="lbl">{{ __('First name') }}</label><input class="in" type="text" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name"></div>
                <div class="field"><label class="lbl">{{ __('Last name') }}</label><input class="in" type="text" name="last_name" value="{{ old('last_name') }}" required autocomplete="family-name"></div>
            </div>
            <div class="field"><label class="lbl">{{ __('Email') }}</label><input class="in" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
            <div class="field"><label class="lbl">{{ __('Country') }}</label>
                <select class="in" name="country">
                    <option value="">— {{ __('Select') }} —</option>
                    @foreach(config('devliopay.countries', []) as $code => $name)
                        <option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field"><label class="lbl">{{ __('Password') }}</label><input class="in" type="password" name="password" required autocomplete="new-password"></div>
            <div class="field"><label class="lbl">{{ __('Confirm password') }}</label><input class="in" type="password" name="password_confirmation" required autocomplete="new-password"></div>
            @if($turnstileKey = \App\Models\Setting::get('site.turnstile_site_key'))
                <div class="cf-turnstile" data-sitekey="{{ $turnstileKey }}"></div>
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            @endif
            <button class="btn block lg" type="submit">{{ __('Register') }}</button>
        </form>
    </div>
</div>
@endsection
