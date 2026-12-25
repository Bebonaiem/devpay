@extends('layout')

@section('title', __('New password'))

@section('content')
<div class="authwrap">
    <aside class="authside">
        <div class="kicker">{{ __('Almost done') }}</div>
        <div class="big">{{ __('Pick something strong.') }}</div>
        <p class="mut">{{ __('Eight characters minimum. A passphrase beats a clever password.') }}</p>
        <ul class="check-list" style="margin-top:18px">
            <li>@include('partials.icon', ['name' => 'shield']) {{ __('Unique to this account') }}</li>
            <li>@include('partials.icon', ['name' => 'key']) {{ __('Stored hashed — never readable') }}</li>
        </ul>
    </aside>

    <div class="authform">
        <h1>{{ __('New password') }}</h1>
        <p class="auth-sub">{{ __('Choose a new password for your account.') }}</p>
        <form method="POST" action="{{ route('password.update') }}" data-submit-loading>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="field">
                <label class="lbl" for="reset-email">{{ __('Email') }}</label>
                <div class="in-wrap">
                    @include('partials.icon', ['name' => 'mail'])
                    <input id="reset-email" class="in" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email">
                </div>
            </div>
            <div class="field">
                <label class="lbl" for="reset-password">{{ __('Password') }}</label>
                <div class="in-wrap has-action">
                    <input id="reset-password" class="in" type="password" name="password" required autocomplete="new-password" minlength="8">
                    <button class="in-action" type="button" data-pw-toggle="reset-password" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                </div>
            </div>
            <div class="field">
                <label class="lbl" for="reset-password-confirm">{{ __('Confirm password') }}</label>
                <div class="in-wrap has-action">
                    <input id="reset-password-confirm" class="in" type="password" name="password_confirmation" required autocomplete="new-password">
                    <button class="in-action" type="button" data-pw-toggle="reset-password-confirm" aria-label="{{ __('Show password') }}">@include('partials.icon', ['name' => 'eye'])</button>
                </div>
            </div>
            <button class="btn block lg" type="submit">{{ __('Change password') }}</button>
        </form>
    </div>
</div>
@endsection
