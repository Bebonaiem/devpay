@extends('layout')

@section('title', '404')

@section('content')
<section class="section" style="padding-top:64px">
    <div class="result">
        <div class="err-code">404</div>
        <h1>{{ __('Lost in the datacenter?') }}</h1>
        <p class="mut">{{ __('This page does not exist or was moved.') }}</p>
        <div class="hero-cta" style="justify-content:center">
            <a class="btn" href="{{ route('home') }}">{{ __('Back home') }}</a>
            <a class="btn ghost" href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a>
        </div>
    </div>
</section>
@endsection
