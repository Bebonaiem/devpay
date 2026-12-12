@extends('layout')

@section('title', __('Cart'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="page-head tight">
        <div class="ph-main">
            <div class="kicker">{{ __('Cart') }}</div>
            <h1>{{ __('Almost playing.') }}</h1>
            <p class="sub">{{ __('Review your order, apply a coupon, then check out.') }}</p>
        </div>
    </div>

    <div class="steps2" aria-label="{{ __('Checkout steps') }}">
        <span class="st cur"><span class="n">1</span><span>{{ __('Cart') }}</span></span>
        <span class="bar"></span>
        <span class="st"><span class="n">2</span><span>{{ __('Review') }}</span></span>
        <span class="bar"></span>
        <span class="st"><span class="n">3</span><span>{{ __('Pay') }}</span></span>
    </div>

    @if(count($items))
        <div class="cart-grid">
            <div>
                <div class="card" style="padding:4px 20px" data-reveal>
                    @foreach($items as $i => $row)
                        @php($lineBase = (float) ($row['product']->priceFor($row['line']['cycle'])?->price ?? 0) + (float) ($row['optionsPrice'] ?? 0))
                        <div class="line-item">
                            <span class="li-thumb" aria-hidden="true">
                                @if($row['product']->imageUrl())
                                    <img src="{{ $row['product']->imageUrl() }}" alt="">
                                @else
                                    {{ mb_substr($row['product']->name(), 0, 1) }}
                                @endif
                            </span>
                            <div class="li-main">
                                <a class="li-title" href="{{ route('shop.show', $row['product']->slug) }}" style="color:var(--txt)">{{ $row['product']->name() }}</a>
                                <div class="li-sub">{{ \App\Services\BillingService::cycleLabel($row['line']['cycle']) }}
                                    @if(! empty($row['line']['meta']['server_name'])) · <span class="mono">{{ $row['line']['meta']['server_name'] }}</span>@endif
                                </div>
                                @foreach(($row['options'] ?? []) as $opt)
                                    <div class="li-sub">+ {{ $opt['label'] }}: {{ $opt['value'] }} · <span class="mono">{{ \App\Services\BillingService::money((float) $opt['price']) }}</span></div>
                                @endforeach
                            </div>
                            <span class="li-price">{{ \App\Services\BillingService::money($lineBase) }}</span>
                            <form method="POST" action="{{ route('cart.remove', $i) }}">
                                @csrf @method('DELETE')
                                <button class="li-remove" type="submit" aria-label="{{ __('Remove') }}" title="{{ __('Remove') }}">@include('partials.icon', ['name' => 'trash'])</button>
                            </form>
                        </div>
                    @endforeach
                </div>
                <div class="between mt-16">
                    <a class="backlink" href="{{ route('shop.index') }}">@include('partials.icon', ['name' => 'arrow-left']) {{ __('Continue shopping') }}</a>
                </div>
            </div>

            <aside class="card hot summary" data-reveal>
                <span class="flag">{{ __('Order summary') }}</span>

                <form method="POST" action="{{ route('cart.coupon') }}" class="frow" style="margin-top:6px">
                    @csrf
                    <input class="in mono cart-coupon" type="text" name="code" value="{{ session('coupon') }}" placeholder="{{ __('Coupon code') }}" aria-label="{{ __('Coupon') }}" style="text-transform:uppercase" autocomplete="off">
                    <button class="btn dark" type="submit" style="white-space:nowrap">{{ __('Apply') }}</button>
                </form>
                @if(session('coupon'))
                    <p class="faint tiny" style="margin:8px 0 0">{{ __('Coupon applied.') }} <span class="mono">{{ session('coupon') }}</span></p>
                @endif

                @if($quote)
                    <div class="totals mt-16">
                        <dl class="kvlist">
                        <div class="kv"><dt>{{ __('Subtotal') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['subtotal']) }}</dd></div>
                        @if($quote['setup_fee'] > 0)<div class="kv"><dt>{{ __('Setup fee') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['setup_fee']) }}</dd></div>@endif
                        @if($quote['discount'] > 0)<div class="kv"><dt>{{ __('Discount') }}</dt><dd style="color:var(--ok)">−{{ \App\Services\BillingService::money((float) $quote['discount']) }}</dd></div>@endif
                        @if($quote['tax'] > 0)<div class="kv"><dt>{{ __('Tax') }}</dt><dd>{{ \App\Services\BillingService::money((float) $quote['tax']) }}</dd></div>@endif
                        </dl>
                        <div class="total-row">
                            <span class="t-label">{{ __('Total') }}</span>
                            <span class="t-value">{{ \App\Services\BillingService::dual((float) $quote['total'])['display'] }}</span>
                        </div>
                        @unless(\App\Services\BillingService::dual((float) $quote['total'])['same'])
                            <p class="exact-note">{{ __('Charged exactly :amount', ['amount' => \App\Services\BillingService::dual((float) $quote['total'])['exact']]) }}</p>
                        @endunless
                    </div>
                @endif

                <a class="btn block lg" href="{{ route('checkout.index') }}" style="margin-top:16px">{{ __('Checkout') }} @include('partials.icon', ['name' => 'arrow-right'])</a>

                <ul class="trust-list">
                    <li>@include('partials.icon', ['name' => 'lock']) {{ __('Secure checkout — we never see your card') }}</li>
                    <li>@include('partials.icon', ['name' => 'clock']) {{ __('Online in about 2 minutes') }}</li>
                    <li>@include('partials.icon', ['name' => 'shield']) {{ __('Cancel-safe grace period') }}</li>
                </ul>
            </aside>
        </div>
    @else
        <div class="empty-state" data-reveal>
            <span class="es-ico">@include('partials.icon', ['name' => 'basket'])</span>
            <h2>{{ __('Your cart is empty.') }}</h2>
            <p>{{ __('Pick a plan and your server will be online in minutes.') }}</p>
            <div class="es-actions">
                <a class="btn" href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a>
                <a class="btn ghost" href="{{ route('status') }}">{{ __('Server status') }}</a>
            </div>
        </div>
    @endif
</section>
@endsection
