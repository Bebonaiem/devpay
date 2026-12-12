@extends('layout')

@section('title', __('Verify email'))

@section('content')
<div class="authwrap">
    <aside class="authside">
        <div class="kicker">{{ __('One last step') }}</div>
        <div class="big">{{ __('Check your inbox.') }}</div>
        <p class="mut">{{ __('We sent a 6-digit code. It expires in 15 minutes.') }}</p>
        <ul class="check-list" style="margin-top:18px">
            <li>@include('partials.icon', ['name' => 'mail']) {{ __('Wrong address? Register again below.') }}</li>
            <li>@include('partials.icon', ['name' => 'clock']) {{ __('No code after a minute? Resend it.') }}</li>
        </ul>
    </aside>

    <div class="authform">
        <h1>{{ __('Verify email') }}</h1>
        <p class="auth-sub">{{ __('Enter the code we emailed you.') }}</p>
        <form method="POST" action="{{ route('verification.verify') }}" data-submit-loading>
            @csrf
            <div class="field">
                <label class="lbl" for="verify-email">{{ __('Email') }}</label>
                <div class="in-wrap">
                    @include('partials.icon', ['name' => 'mail'])
                    <input id="verify-email" class="in" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email">
                </div>
            </div>
            <div class="field">
                <label class="lbl" for="verify-code">{{ __('Verification code') }}</label>
                <input id="verify-code" class="in mono" type="text" name="code" inputmode="numeric" maxlength="6" placeholder="123456" required autocomplete="one-time-code" style="font-size:1.5rem;letter-spacing:8px;text-align:center">
            </div>
            <button class="btn block lg" type="submit">{{ __('Verify & log in') }}</button>
        </form>

        <form method="POST" action="{{ route('verification.resend') }}" style="margin-top:10px">
            @csrf
            <input type="hidden" name="email" value="{{ old('email', $email) }}">
            <button class="btn ghost block" type="submit">{{ __('Resend code') }}</button>
        </form>
        <p class="auth-alt"><a href="{{ route('register') }}">{{ __('Wrong email? Register again') }}</a></p>
    </div>
</div>
@endsection
