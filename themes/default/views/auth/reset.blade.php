@extends('layout')

@section('title', __('New password'))

@section('content')
<div class="authwrap">
    <div class="authside">
        <div class="kicker">{{ __('Almost done') }}</div>
        <div class="big">{{ __('Pick something strong.') }}</div>
        <p class="mut">{{ __('Eight characters minimum. A passphrase beats a clever password.') }}</p>
    </div>
    <div class="authform">
        <h1>{{ __('New password') }}</h1>
        <form method="POST" action="{{ route('password.update') }}" style="margin-top:16px">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="field"><label class="lbl">{{ __('Email') }}</label><input class="in" type="email" name="email" value="{{ old('email', $email) }}" required></div>
            <div class="field"><label class="lbl">{{ __('Password') }}</label><input class="in" type="password" name="password" required></div>
            <div class="field"><label class="lbl">{{ __('Confirm password') }}</label><input class="in" type="password" name="password_confirmation" required></div>
            <button class="btn block lg" type="submit">{{ __('Change password') }}</button>
        </form>
    </div>
</div>
@endsection
