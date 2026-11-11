@extends('layout')

@section('title', __('Login'))

@section('content')
<div class="authwrap">
    <div class="authside">
        <div class="kicker">{{ __('Welcome back') }}</div>
        <div class="big">{{ __('Your servers kept running while you were gone.') }}</div>
        <p class="mut">{{ __('Check invoices, renew plans, and talk to support — all in one place.') }}</p>
        <div class="console" style="margin-top:22px" aria-hidden="true">
            <div class="console-body"><span class="g">✓</span> node-02 <span class="mut">online · 37 {{ __('servers') }}</span>
<span class="g">✓</span> node-03 <span class="mut">online · 41 {{ __('servers') }}</span></div>
        </div>
    </div>
    <div class="authform">
        <h1>{{ __('Login') }}</h1>
        <p class="mut" style="font-size:.9rem">{{ __('Back to your fleet.') }}</p>
        <form method="POST" action="{{ route('login') }}" style="margin-top:16px">
            @csrf
            <div class="field"><label class="lbl">{{ __('Email') }}</label><input class="in" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
            <div class="field"><label class="lbl">{{ __('Password') }}</label><input class="in" type="password" name="password" required autocomplete="current-password"></div>
            <label class="check"><input type="checkbox" name="remember" value="1"> <span class="keep">{{ __('Remember me') }}</span></label>
            <button class="btn block lg" type="submit">{{ __('Login') }}</button>
        </form>
        <p class="mut" style="margin-top:16px;font-size:.9rem"><a href="{{ route('register') }}">{{ __('No account? Register') }}</a> · <a href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a></p>
    </div>
</div>
@endsection
