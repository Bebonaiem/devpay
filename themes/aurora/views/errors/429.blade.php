@extends('layout')

@section('title', '429')

@section('content')
<section class="section" style="padding-top:64px">
    <div class="result">
        <div class="err-code amb">429</div>
        <h1>{{ __('Too many requests.') }}</h1>
        <p class="mut">{{ __('Slow down — you clicked too fast. Wait a minute and try again.') }}</p>
        <div class="hero-cta" style="justify-content:center">
            <a class="btn" href="{{ url()->previous() === url()->current() ? route('home') : url()->previous() }}">{{ __('Go back') }}</a>
            <a class="btn ghost" href="{{ route('home') }}">{{ __('Back home') }}</a>
        </div>
    </div>
</section>
@endsection
