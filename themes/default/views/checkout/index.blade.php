@extends('layout')

@section('title', __('Checkout'))

@section('content')
<section class="section" style="padding-top:34px">
    <div class="kicker">{{ __('Checkout') }}</div>
    <h1>{{ __('Last step before playtime.') }}</h1>
    <div class="steps" style="max-width:640px">
        <div class="done">{{ __('Cart') }}</div>
        <div class="done">{{ __('Review') }}</div>
        <div>{{ __('Pay') }}</div>
    </div>

    <div class="grid2" style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start">
        <div class="card" data-reveal>
            <h3>{{ __('Order summary') }}</h3>
            @php($totalDual = \App\Services\BillingService::dual((float) $quote['total']))
            <dl class="spec">
                <div><dt>{{ __('Subtotal') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['subtotal']) }}</dd></div>
                @if($quote['setup_fee'] > 0)<div><dt>{{ __('Setup fee') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['setup_fee']) }}</dd></div>@endif
                @if($quote['discount'] > 0)<div><dt>{{ __('Discount') }}</dt><dd>−{{ \App\Services\BillingService::money((float) $quote['discount']) }}</dd></div>@endif
                @if($quote['tax'] > 0)<div><dt>{{ __('Tax') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['tax']) }}</dd></div>@endif
                <div><dt><strong>{{ __('Total') }}</strong></dt><dd><strong>{{ $totalDual['display'] }}</strong></dd></div>
            </dl>
            @unless($totalDual['same'])<p class="mut" style="font-size:.8rem;margin:10px 0 0">{{ __('Charged exactly :amount', ['amount' => $totalDual['exact']]) }}</p>@endunless
        </div>

        <div class="card hot" data-reveal>
            <span class="flag">{{ __('Pay') }}</span>
            <form method="POST" action="{{ route('checkout.store') }}">
                @csrf
                <label class="check"><input type="checkbox" name="use_wallet" value="1"> <span>{{ __('Pay with wallet balance first') }} (<span class="mono">{{ \App\Services\BillingService::money((float) auth()->user()->balance) }}</span>)</span></label>
                <div class="field">
                    <label class="lbl">{{ __('Payment gateway') }}</label>
                    <select class="in" name="gateway">
                        @foreach($gateways as $gw)
                            <option value="{{ $gw['slug'] }}">{{ $gw['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn block lg" type="submit">{{ __('Pay :amount', ['amount' => \App\Services\BillingService::money((float) $quote['total'])]) }}</button>
                <p class="mut" style="font-size:.8rem;margin:10px 0 0;text-align:center">@include('partials.icon', ['name' => 'lock']) {{ __('Secured by Stripe. We never see your card.') }}</p>
            </form>
        </div>
    </div>
</section>
@endsection
