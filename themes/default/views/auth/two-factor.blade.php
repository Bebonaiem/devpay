@extends('layout')

@section('title', __('Two-factor check'))

@section('content')
<div class="authwrap">
    <aside class="authside">
        <div class="kicker">{{ __('Second lock') }}</div>
        <div class="big">{{ __('Password was right. One more thing.') }}</div>
        <p class="mut">{{ __('Open your authenticator app — or use a recovery code.') }}</p>
        <ul class="check-list" style="margin-top:18px">
            <li>@include('partials.icon', ['name' => 'shield']) {{ __('This step blocks stolen passwords.') }}</li>
            <li>@include('partials.icon', ['name' => 'key']) {{ __('Recovery codes work once each.') }}</li>
        </ul>
    </aside>

    <div class="authform">
        <h1>{{ __('Two-factor check') }}</h1>
        <p class="auth-sub">{{ __('Enter the 6-digit code from your app.') }}</p>
        <form method="POST" action="{{ route('two-factor.verify') }}" data-submit-loading>
            @csrf
            <div class="field">
                <label class="lbl" for="2fa-login-code">{{ __('6-digit code or recovery code') }}</label>
                <input id="2fa-login-code" class="in mono" type="text" name="code" required autocomplete="one-time-code" autofocus style="font-size:1.35rem;letter-spacing:5px;text-align:center">
            </div>
            <button class="btn block lg" type="submit">{{ __('Verify & log in') }}</button>
        </form>
        <p class="auth-alt"><a href="{{ route('login') }}">{{ __('Back to login') }}</a></p>
    </div>
</div>
@endsection
