@extends('layout')

@section('title', __('Two-factor check'))

@section('content')
<div class="authwrap">
    <div class="authside">
        <div class="kicker">{{ __('Second lock') }}</div>
        <div class="big">{{ __('Password was right. One more thing.') }}</div>
        <p class="mut">{{ __('Open your authenticator app — or use a recovery code.') }}</p>
    </div>
    <div class="authform">
        <h1>{{ __('Two-factor check') }}</h1>
        <form method="POST" action="{{ route('two-factor.verify') }}" style="margin-top:16px">
            @csrf
            <div class="field"><label class="lbl">{{ __('6-digit code or recovery code') }}</label><input class="in mono" type="text" name="code" required style="font-size:1.3rem;letter-spacing:4px;text-align:center"></div>
            <button class="btn block lg" type="submit">{{ __('Verify & log in') }}</button>
        </form>
    </div>
</div>
@endsection
