@extends('account')

@section('title', __('Enable 2FA'))

@section('acc')
<section class="section" style="padding-top:26px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('security.index') }}">{{ __('Security') }}</a>
        <span class="sep">/</span>
        <span class="cur">{{ __('Enable 2FA') }}</span>
    </nav>

    <div class="page-head tight">
        <div class="ph-main">
            <div class="kicker">{{ __('Two-factor authentication') }}</div>
            <h1>{{ __('Scan, then prove it.') }}</h1>
            <p class="sub">{{ __('One extra step at login — a much harder account to steal.') }}</p>
        </div>
    </div>

    <div class="grid-2">
        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('1. Scan the code') }}</h2></div>
            <p class="mut small">{{ __('Open Google Authenticator, Authy or 1Password and scan this QR code.') }}</p>
            @if($qr)
                <div class="qr-box">{!! $qr !!}</div>
            @endif
            <div class="field">
                <label class="lbl">{{ __('Or enter the key manually') }}</label>
                <div class="frow">
                    <code class="addr" id="2fa-key" style="flex:1;overflow-wrap:anywhere">{{ $manualKey }}</code>
                    <button class="btn dark sm" type="button" data-copy-target="#2fa-key" data-copied-text="{{ __('Copied!') }}" aria-label="{{ __('Copy') }}">@include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy') }}</span></button>
                </div>
            </div>
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('2. Confirm the code') }}</h2></div>
            <form method="POST" action="{{ route('two-factor.confirm') }}" data-submit-loading>
                @csrf
                <div class="field">
                    <label class="lbl" for="2fa-code">{{ __('6-digit code') }}</label>
                    <input class="in mono" id="2fa-code" type="text" name="code" inputmode="numeric" maxlength="6" required autocomplete="one-time-code" style="font-size:1.5rem;letter-spacing:8px;text-align:center">
                    <div class="help">{{ __('The code refreshes every 30 seconds.') }}</div>
                </div>
                <button class="btn block" type="submit">{{ __('Confirm & enable') }}</button>
            </form>
            <ul class="trust-list">
                <li>@include('partials.icon', ['name' => 'key']) {{ __('Recovery codes will be shown once after setup.') }}</li>
            </ul>
        </div>
    </div>
</section>
@endsection
