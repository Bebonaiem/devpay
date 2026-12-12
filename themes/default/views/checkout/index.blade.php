@extends('layout')

@section('title', __('Checkout'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="page-head tight">
        <div class="ph-main">
            <div class="kicker">{{ __('Checkout') }}</div>
            <h1>{{ __('Last step before playtime.') }}</h1>
            <p class="sub">{{ __('Pick how you want to pay. Your server starts as soon as payment clears.') }}</p>
        </div>
    </div>

    <div class="steps2" aria-label="{{ __('Checkout steps') }}">
        <span class="st done"><span class="n">1</span><span>{{ __('Cart') }}</span></span>
        <span class="bar"></span>
        <span class="st cur"><span class="n">2</span><span>{{ __('Review') }}</span></span>
        <span class="bar"></span>
        <span class="st"><span class="n">3</span><span>{{ __('Pay') }}</span></span>
    </div>

    @php($balance = (float) auth()->user()->balance)
    @php($total = (float) $quote['total'])
    <form method="POST" action="{{ route('checkout.store') }}" data-submit-loading>
        @csrf
        <div class="checkout-grid">
            <div class="stack">
                <section class="card" data-reveal>
                    <div class="card-head">
                        <h2>{{ __('Your order') }}</h2>
                        <a class="small" href="{{ route('cart.index') }}">{{ __('Edit') }}</a>
                    </div>
                    @foreach($items as $row)
                        @php($linePrice = (float) ($row['product']->priceFor($row['line']['cycle'])?->price ?? 0) + (float) $row['optionsPrice'])
                        <div class="line-item" style="padding:12px 0">
                            <span class="li-thumb" aria-hidden="true" style="width:44px;height:44px;font-size:1rem">
                                @if($row['product']->imageUrl())
                                    <img src="{{ $row['product']->imageUrl() }}" alt="">
                                @else
                                    {{ mb_substr($row['product']->name(), 0, 1) }}
                                @endif
                            </span>
                            <div class="li-main">
                                <div class="li-title">{{ $row['product']->name() }}</div>
                                <div class="li-sub">{{ \App\Services\BillingService::cycleLabel($row['line']['cycle']) }}
                                    @foreach(($row['options'] ?? []) as $opt)
                                        · {{ $opt['label'] }}: {{ $opt['value'] }}
                                    @endforeach
                                </div>
                            </div>
                            <span class="li-price">{{ \App\Services\BillingService::money($linePrice) }}</span>
                        </div>
                    @endforeach
                </section>

                <section class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Payment method') }}</h2></div>

                    @forelse($gateways as $gw)
                        <label class="pay-opt">
                            <input type="radio" name="gateway" value="{{ $gw['slug'] }}" @checked($loop->first)>
                            <span class="po-main">
                                <span class="po-name">{{ $gw['name'] }}</span>
                                <span class="po-sub">{{ __('You will be redirected to :gateway to complete payment.', ['gateway' => $gw['name']]) }}</span>
                            </span>
                            <span class="po-badge {{ $gw['slug'] === 'manual' ? 'manual' : '' }}">{{ $gw['slug'] === 'manual' ? __('Manual') : __('Instant') }}</span>
                        </label>
                    @empty
                        <div class="notice warning" style="margin:0">
                            <span class="eico">@include('partials.icon', ['name' => 'alert'])</span>
                            <div>{{ __('No payment gateway is enabled right now. You can still pay from your wallet balance if it covers the total.') }}</div>
                        </div>
                    @endforelse
                </section>

                <section class="wallet-box" data-reveal>
                    <div class="wb-top">
                        <span class="eico">@include('partials.icon', ['name' => 'wallet'])</span>
                        <div>
                            <strong>{{ __('Wallet balance') }}</strong>
                            <div class="small mut">{{ $balance >= $total ? __('Covers the full total') : __('Can be applied as partial credit') }}</div>
                        </div>
                        <span class="wb-balance">{{ \App\Services\BillingService::money($balance) }}</span>
                    </div>
                    <label class="switch" style="padding-bottom:0">
                        <input type="checkbox" name="use_wallet" value="1" @checked($balance > 0)>
                        <span class="sw-text">
                            <strong>{{ __('Use wallet balance') }}</strong>
                            <small>{{ __('We credit it first, then charge the rest to the gateway.') }}</small>
                        </span>
                    </label>
                </section>

                <section class="card flat" data-reveal>
                    <div class="card-head"><h2>{{ __('After payment') }}</h2></div>
                    <ol class="timeline-list">
                        <li><strong>{{ __('Provisioning starts') }}</strong><span class="mut small">{{ __('Your server is created automatically — usually under two minutes.') }}</span></li>
                        <li><strong>{{ __('You get the panel link') }}</strong><span class="mut small">{{ __('It appears in My Services with the connection address.') }}</span></li>
                        <li><strong>{{ __('Invoice and receipt') }}</strong><span class="mut small">{{ __('Both are emailed and kept under Invoices.') }}</span></li>
                    </ol>
                </section>
            </div>

            <aside class="card hot summary" data-reveal>
                <span class="flag">{{ __('Order summary') }}</span>

                @php($dual = \App\Services\BillingService::dual($total))
                <div class="totals" style="margin-top:8px">
                    <dl class="kvlist">
                    <div class="kv"><dt>{{ __('Subtotal') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['subtotal']) }}</dd></div>
                    @if($quote['setup_fee'] > 0)<div class="kv"><dt>{{ __('Setup fee') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['setup_fee']) }}</dd></div>@endif
                    @if($quote['discount'] > 0)<div class="kv"><dt>{{ __('Discount') }}</dt><dd style="color:var(--ok)">−{{ \App\Services\BillingService::money((float) $quote['discount']) }}</dd></div>@endif
                    @if($quote['tax'] > 0)<div class="kv"><dt>{{ __('Tax') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['tax']) }}</dd></div>@endif
                    </dl>
                    <div class="total-row">
                        <span class="t-label">{{ __('Total') }}</span>
                        <span class="t-value">{{ $dual['display'] }}</span>
                    </div>
                    @unless($dual['same'])
                        <p class="exact-note">{{ __('Charged exactly :amount', ['amount' => $dual['exact']]) }}</p>
                    @endunless
                </div>

                <button class="btn block lg" type="submit">
                    @include('partials.icon', ['name' => 'lock'])
                    {{ __('Pay :amount', ['amount' => \App\Services\BillingService::money($total)]) }}
                </button>

                <p class="faint tiny" style="margin:10px 0 0;text-align:center">
                    {{ collect($gateways)->contains('slug', 'stripe') ? __('Secured by Stripe. We never see your card.') : __('Encrypted checkout.') }}
                </p>

                <ul class="trust-list">
                    <li>@include('partials.icon', ['name' => 'clock']) {{ __('Online in about 2 minutes') }}</li>
                    <li>@include('partials.icon', ['name' => 'shield']) {{ __('Grace period before anything stops') }}</li>
                    <li>@include('partials.icon', ['name' => 'ticket']) {{ __('Human support if something goes wrong') }}</li>
                </ul>
            </aside>
        </div>
    </form>
</section>
@endsection
