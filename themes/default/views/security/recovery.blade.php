@extends('account')

@section('title', __('Recovery codes'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Two-factor authentication') }}</div>
    <h1>{{ __('Enabled! Save these codes.') }}</h1>
    <div class="notice warning">{{ __('Each recovery code works once. Store them somewhere safe — they are your way back in without the phone.') }}</div>
    <div class="card" data-reveal>
        <div class="mono" style="font-size:1.05rem;line-height:2.2">
            @foreach($codes as $code)<div>{{ $code }}</div>@endforeach
        </div>
        <a class="btn block" href="{{ route('security.index') }}" style="margin-top:14px">{{ __('Done — back to security') }}</a>
    </div>
</section>
@endsection
