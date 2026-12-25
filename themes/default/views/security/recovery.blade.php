@extends('account')

@section('title', __('Recovery codes'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head tight">
        <div class="ph-main">
            <div class="kicker">{{ __('Two-factor authentication') }}</div>
            <h1>{{ __('Enabled! Save these codes.') }}</h1>
            <p class="sub">{{ __('Each recovery code works once. Store them somewhere safe — they are your way back in without the phone.') }}</p>
        </div>
    </div>

    <div class="card" data-reveal style="max-width:640px">
        <div class="codes-grid" id="recovery-codes">
            @foreach($codes as $code)<code>{{ $code }}</code>@endforeach
        </div>
        <div class="row-flex mt-16">
            <button class="btn dark" type="button" data-copy-target="#recovery-codes" data-copied-text="{{ __('Copied!') }}">@include('partials.icon', ['name' => 'copy']) {{ __('Copy all') }}</button>
            <a class="btn ghost" href="{{ route('security.index') }}">{{ __('Back to security') }}</a>
        </div>
        <p class="faint tiny mt-16" style="margin-bottom:0">{{ __('Store them in a password manager — not in a chat or email to yourself.') }}</p>
    </div>
</section>
@endsection
