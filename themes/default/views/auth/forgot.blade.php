@extends('layout')

@section('title', __('Reset password'))

@section('content')
<div class="authwrap">
    <div class="authside">
        <div class="kicker">{{ __('Locked out?') }}</div>
        <div class="big">{{ __('One link and you are back in.') }}</div>
        <p class="mut">{{ __('We email you a signed reset link. It expires in 60 minutes.') }}</p>
    </div>
    <div class="authform">
        <h1>{{ __('Reset password') }}</h1>
        <form method="POST" action="{{ route('password.email') }}" style="margin-top:16px">
            @csrf
            <div class="field"><label class="lbl">{{ __('Email') }}</label><input class="in" type="email" name="email" value="{{ old('email') }}" required></div>
            <button class="btn block lg" type="submit">{{ __('Send reset link') }}</button>
        </form>
        <p class="mut" style="margin-top:16px;font-size:.9rem"><a href="{{ route('login') }}">{{ __('Back to login') }}</a></p>
    </div>
</div>
@endsection
