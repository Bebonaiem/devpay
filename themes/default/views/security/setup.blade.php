@extends('account')

@section('title', __('Enable 2FA'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Two-factor authentication') }}</div>
    <h1>{{ __('Scan, then prove it.') }}</h1>
    <div class="card" data-reveal>
        <p class="mut">{{ __('1. Open Google Authenticator / Authy / 1Password.') }}<br>{{ __('2. Scan the code or enter the key manually.') }}<br>{{ __('3. Type the 6-digit code below.') }}</p>
        @if($qr)
            <div style="background:#fff;padding:14px;border-radius:10px;display:inline-block">{!! $qr !!}</div>
        @endif
        <p><code class="addr">{{ $manualKey }}</code></p>
        <form method="POST" action="{{ route('two-factor.confirm') }}">
            @csrf
            <div class="field"><label class="lbl">{{ __('6-digit code') }}</label><input class="in mono" type="text" name="code" inputmode="numeric" maxlength="6" required style="font-size:1.4rem;letter-spacing:6px;text-align:center"></div>
            <button class="btn block" type="submit">{{ __('Confirm & enable') }}</button>
        </form>
    </div>
</section>
@endsection
