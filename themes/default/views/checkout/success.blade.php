@extends('layout')

@section('title', __('Payment result'))

@section('content')
<section class="section" style="padding-top:56px;text-align:center">
    @if($invoice->status === 'paid')
        <div style="margin-bottom:8px">@include('partials.icon', ['name' => 'check', 'class' => 'eico-xl'])</div>
        <h1>{{ __('Payment successful!') }}</h1>
        <p class="mut">{{ __('Invoice') }} <span class="mono">#{{ $invoice->id }}</span> {{ __('is settled.') }} {{ __('Your service is being provisioned. Check My Services in a minute.') }}</p>
        <div class="hero-cta" style="justify-content:center">
            <a class="btn lg" href="{{ route('dashboard') }}">{{ __('Go to dashboard') }}</a>
            <a class="btn ghost" href="{{ route('services.index') }}">{{ __('My Services') }}</a>
        </div>
    @else
        <h1>{{ __('Invoice created') }}</h1>
        @if(! empty($verified) && ! $verified['ok'])
            <div class="notice warning">{{ $verified['message'] }} {{ __('If you just paid, wait a moment and refresh — the webhook may still be on its way.') }}</div>
        @endif
        <p class="mut">{{ __('Invoice') }} <span class="mono">#{{ $invoice->id }}</span> — {{ $invoice->total }} {{ $invoice->currency }} — <span class="pill">{{ $invoice->status }}</span></p>
        <p class="mut">{{ __('Complete the payment to activate your service.') }}</p>
        <a class="btn lg" href="{{ route('invoices.show', $invoice) }}">{{ __('View invoice') }}</a>
    @endif
</section>
@endsection
