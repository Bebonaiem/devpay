@extends('layout')

@section('title', __('Verify email'))

@section('content')
<div class="authwrap">
    <div class="authside">
        <div class="kicker">{{ __('One last step') }}</div>
        <div class="big">{{ __('Check your inbox.') }}</div>
        <p class="mut">{{ __('We sent a 6-digit code. It expires in 15 minutes.') }}</p>
    </div>
    <div class="authform">
        <h1>{{ __('Verify email') }}</h1>
        <form method="POST" action="{{ route('verification.verify') }}" style="margin-top:16px">
            @csrf
            <div class="field"><label class="lbl">{{ __('Email') }}</label><input class="in" type="email" name="email" value="{{ old('email', $email) }}" required></div>
            <div class="field"><label class="lbl">{{ __('Verification code') }}</label><input class="in mono" type="text" name="code" inputmode="numeric" maxlength="6" placeholder="123456" required style="font-size:1.4rem;letter-spacing:6px;text-align:center"></div>
            <button class="btn block lg" type="submit">{{ __('Verify & log in') }}</button>
        </form>
        <form method="POST" action="{{ route('verification.resend') }}" style="margin-top:12px">
            @csrf
            <input type="hidden" name="email" value="{{ old('email', $email) }}">
            <button class="btn ghost block" type="submit">{{ __('Resend code') }}</button>
        </form>
    </div>
</div>
@endsection
