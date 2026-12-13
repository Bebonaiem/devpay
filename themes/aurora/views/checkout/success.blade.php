@extends('layout')

@section('title', __('Payment result'))

@section('content')
<section class="section" style="padding-top:48px">
    @if($invoice->status === 'paid')
        <div class="result" data-reveal>
            <div class="eico-xl">@include('partials.icon', ['name' => 'check'])</div>
            <div class="kicker" style="justify-content:center">{{ __('Payment result') }}</div>
            <h1>{{ __('Payment successful!') }}</h1>
            <p class="mut" style="font-size:1.02rem">{{ __('Invoice') }} <span class="mono">{{ $invoice->displayNumber() }}</span> {{ __('is settled.') }} {{ __('Your service is being provisioned. Check My Services in a minute.') }}</p>

            <div class="result-card">
                <dl class="kvlist">
                <div class="kv"><dt>{{ __('Invoice') }}</dt><dd>{{ $invoice->displayNumber() }}</dd></div>
                <div class="kv"><dt>{{ __('Amount') }}</dt><dd>{{ \App\Services\BillingService::moneyIn((float) $invoice->total, (string) $invoice->currency) }}</dd></div>
                <div class="kv"><dt>{{ __('Status') }}</dt><dd><span class="pill ok">{{ __($invoice->status) }}</span></dd></div>
                </dl>
            </div>

            <div class="hero-cta" style="justify-content:center">
                <a class="btn lg" href="{{ route('services.index') }}">@include('partials.icon', ['name' => 'server']) {{ __('My Services') }}</a>
                <a class="btn ghost lg" href="{{ route('invoices.show', $invoice) }}">{{ __('View invoice') }}</a>
            </div>

            <div class="next-steps">
                <div class="ns"><span class="n">1</span><div><strong>{{ __('Provisioning') }}</strong><p class="mut small">{{ __('Your server is being created automatically — usually under two minutes.') }}</p></div></div>
                <div class="ns"><span class="n">2</span><div><strong>{{ __('Panel access') }}</strong><p class="mut small">{{ __('Open the control panel from My Services to manage files, console and backups.') }}</p></div></div>
                <div class="ns"><span class="n">3</span><div><strong>{{ __('Need a hand?') }}</strong><p class="mut small">{{ __('Open a ticket — a human will answer.') }}</p></div></div>
            </div>
        </div>
    @else
        <div class="result" data-reveal>
            <div class="eico-xl warn">@include('partials.icon', ['name' => 'clock'])</div>
            <div class="kicker" style="justify-content:center">{{ __('Payment result') }}</div>
            <h1>{{ __('Waiting for confirmation') }}</h1>
            <p class="mut">{{ __('Invoice') }} <span class="mono">{{ $invoice->displayNumber() }}</span> — {{ \App\Services\BillingService::moneyIn((float) $invoice->total, (string) $invoice->currency) }} — <span class="pill warn">{{ __($invoice->status) }}</span></p>

            @if(! empty($verified) && ! $verified['ok'])
                <div class="notice warning" style="text-align:start">
                    <span class="eico">@include('partials.icon', ['name' => 'info'])</span>
                    <div>
                        {{ $verified['message'] }}
                        <div class="small mut mt-8">{{ __('If you just paid, wait a moment and refresh — the webhook may still be on its way.') }}</div>
                    </div>
                </div>
            @endif

            <div class="hero-cta" style="justify-content:center">
                <a class="btn lg" href="{{ route('invoices.show', $invoice) }}">{{ __('Complete payment') }}</a>
                <a class="btn ghost" href="{{ route('orders.index') }}">{{ __('Orders') }}</a>
            </div>
        </div>
    @endif
</section>
@endsection
