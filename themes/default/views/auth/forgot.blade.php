@extends('layout')

@section('title', __('Reset password'))

@section('content')
<div class="authwrap">
    <aside class="authside">
        <div class="kicker">{{ __('Locked out?') }}</div>
        <div class="big">{{ __('One link and you are back in.') }}</div>
        <p class="mut">{{ __('We email you a signed reset link. It expires in 60 minutes.') }}</p>
        <ul class="check-list" style="margin-top:18px">
            <li>@include('partials.icon', ['name' => 'mail']) {{ __('Check spam if it does not arrive.') }}</li>
            <li>@include('partials.icon', ['name' => 'clock']) {{ __('The link is single-use.') }}</li>
        </ul>
    </aside>

    <div class="authform">
        <h1>{{ __('Reset password') }}</h1>
        <p class="auth-sub">{{ __('Enter your email and we will send a reset link.') }}</p>
        <form method="POST" action="{{ route('password.email') }}" data-submit-loading>
            @csrf
            <div class="field">
                <label class="lbl" for="forgot-email">{{ __('Email') }}</label>
                <div class="in-wrap">
                    @include('partials.icon', ['name' => 'mail'])
                    <input id="forgot-email" class="in" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus>
                </div>
            </div>
            <button class="btn block lg" type="submit">{{ __('Send reset link') }}</button>
        </form>
        <p class="auth-alt"><a href="{{ route('login') }}">{{ __('Back to login') }}</a></p>
    </div>
</div>
@endsection
