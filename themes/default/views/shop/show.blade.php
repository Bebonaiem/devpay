@extends('layout')

@section('title', $product->name())

@section('content')
<section class="section" style="padding-top:26px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">{{ __('Home') }}</a>
        <span class="sep">/</span>
        <a href="{{ route('shop.index') }}">{{ __('Shop') }}</a>
        @if($product->category)
            <span class="sep">/</span>
            <a href="{{ route('shop.index', ['category' => $product->category->slug]) }}">{{ $product->category->name() }}</a>
        @endif
        <span class="sep">/</span>
        <span class="cur">{{ $product->name() }}</span>
    </nav>

    <div class="product-layout">
        <div class="product-info">
            <div class="kicker">{{ $product->category?->name() ?? ($product->server_type !== 'none' ? __('Game server') : __('Service')) }}</div>
            <h1 style="margin-bottom:10px">{{ $product->name() }}</h1>
            <p class="mut" style="font-size:1.02rem;max-width:44rem">{{ $product->description() }}</p>

            @php($displayCode = \App\Models\Currency::resolveDisplayCode())
            @php($firstPrice = $product->prices->first())

            <div class="mobile-buy">
                <div>
                    <span class="faint tiny">{{ __('From') }}</span>
                    <div class="pc-price">{{ \App\Services\BillingService::money((float) ($firstPrice?->price ?? 0), false) }} <small>{{ $displayCode }}</small></div>
                </div>
                <a class="btn sm" href="#buybox">{{ __('Configure') }}</a>
            </div>

            @if($product->imageUrl())
                <div class="pimg-wrap" style="margin-top:20px">
                    <img class="pimg pimg-hero" src="{{ $product->imageUrl() }}" alt="{{ $product->name() }}">
                </div>
            @else
                <div class="pimg-fallback" style="height:240px;font-size:4.5rem;margin-top:20px" aria-hidden="true">{{ mb_substr($product->name(), 0, 1) }}</div>
            @endif

            <div class="spec-grid">
                <div class="spec-tile"><span class="k">RAM</span><span class="v">{{ $product->settings['memory'] ?? '—' }} MB</span></div>
                <div class="spec-tile"><span class="k">CPU</span><span class="v">{{ $product->settings['cpu'] ?? '—' }}%</span></div>
                <div class="spec-tile"><span class="k">SSD</span><span class="v">{{ $product->settings['disk'] ?? '—' }} MB</span></div>
                <div class="spec-tile"><span class="k">{{ __('Databases') }}</span><span class="v">{{ $product->settings['databases'] ?? 0 }}</span></div>
                <div class="spec-tile"><span class="k">{{ __('Backups') }}</span><span class="v">{{ $product->settings['backups'] ?? 0 }}</span></div>
                <div class="spec-tile"><span class="k">{{ __('Swap') }}</span><span class="v">{{ $product->settings['swap'] ?? 0 }} MB</span></div>
@foreach($product->customFieldDisplay() as $cf)
<div class="spec-tile"><span class="k">{{ $cf['label'] }}</span><span class="v">{{ $cf['value'] }}</span></div>
@endforeach
            </div>

            <div class="card flat" style="margin-top:8px">
                <div class="card-head"><h2>{{ __('What you get') }}</h2></div>
                <ul class="check-list">
                    <li>@include('partials.icon', ['name' => 'check-circle']) {{ __('Instant provisioning') }}</li>
                    <li>@include('partials.icon', ['name' => 'check-circle']) {{ __('Upgrade anytime') }}</li>
                    <li>@include('partials.icon', ['name' => 'check-circle']) {{ __('Grace period included') }}</li>
                    <li>@include('partials.icon', ['name' => 'check-circle']) {{ __('Full panel: console, files, backups') }}</li>
                </ul>
            </div>
        </div>

        <aside class="buybox card hot" id="buybox" aria-label="{{ __('Configure') }}">
            <div class="card-head"><h2>{{ __('Configure') }}</h2><span class="faint tiny">{{ $product->name() }}</span></div>
            <form method="POST" action="{{ route('cart.add', $product) }}" id="orderform">
                @csrf

                <div class="buy-price">
                    <span class="pc-price"><span id="liveprice">{{ \App\Services\BillingService::money((float) ($firstPrice?->price ?? 0), false) }}</span> <small>{{ $displayCode }}</small></span>
                    <span class="faint tiny">{{ __('per billing cycle') }}</span>
                </div>

                <label class="lbl">{{ __('Billing cycle') }}</label>
                <div class="seg" id="cycleseg">
                    @foreach($product->prices as $price)
                        <label>
                            <input type="radio" name="cycle" value="{{ $price->cycle }}" @checked($loop->first)
                                data-price="{{ \App\Services\BillingService::money((float) $price->price, false) }}"
                                data-raw="{{ \App\Models\Currency::convertFromBase((float) $price->price, $displayCode) }}">
                            {{ \App\Services\BillingService::cycleLabel($price->cycle) }}
                        </label>
                    @endforeach
                </div>

                @if($product->server_type !== 'none')
                    <div class="field" style="margin-top:14px">
                        <label class="lbl" for="server_name">{{ __('Server name') }} <span class="faint tiny">({{ __('optional') }})</span></label>
                        <input class="in mono" type="text" id="server_name" name="server_name" maxlength="191" placeholder="survival-01" autocomplete="off">
                    </div>
                @endif

                @foreach($product->configOptions as $opt)
                    <div class="field" style="margin-top:14px">
                        <label class="lbl" @if($opt->type !== 'checkbox') for="opt-{{ $opt->id }}" @endif>
                            {{ $opt->name() }}@if($opt->required)<span class="req">*</span>@endif
                        </label>
                        @if($opt->type === 'select')
                            <select class="in" id="opt-{{ $opt->id }}" name="options[{{ $loop->index }}][value]" data-opt @required($opt->required)>
                                @if(! $opt->required)<option value="" data-price="0">—</option>@endif
                                @foreach(($opt->values ?? []) as $choice)
                                    <option value="{{ $choice['key'] }}" data-price="{{ \App\Models\Currency::convertFromBase((float) ($choice['price'] ?? 0), $displayCode) }}">{{ $choice['label'] }}@if(($choice['price'] ?? 0) > 0) (+{{ \App\Services\BillingService::money((float) $choice['price'], false) }})@endif</option>
                                @endforeach
                            </select>
                            <input type="hidden" name="options[{{ $loop->index }}][option_id]" value="{{ $opt->id }}">
                        @elseif($opt->type === 'number')
                            <div class="in-wrap">
                                <input class="in mono" type="number" id="opt-{{ $opt->id }}" name="options[{{ $loop->index }}][value]" data-opt
                                    data-unit-price="{{ \App\Models\Currency::convertFromBase((float) ($opt->values['price_per_unit'] ?? 0), $displayCode) }}"
                                    min="{{ $opt->values['min'] ?? 0 }}" @if(($opt->values['max'] ?? 0) > 0) max="{{ $opt->values['max'] }}" @endif
                                    value="{{ $opt->values['min'] ?? 0 }}">
                            </div>
                            <input type="hidden" name="options[{{ $loop->index }}][option_id]" value="{{ $opt->id }}">
                            <div class="help">{{ \App\Services\BillingService::money((float) ($opt->values['price_per_unit'] ?? 0), false) }} / {{ __('unit') }}</div>
                        @else
                            <label class="check">
                                <input type="hidden" name="options[{{ $loop->index }}][option_id]" value="{{ $opt->id }}">
                                <input type="checkbox" name="options[{{ $loop->index }}][value]" value="1" data-opt
                                    data-price="{{ \App\Models\Currency::convertFromBase((float) ($opt->values['price'] ?? 0), $displayCode) }}">
                                <span>{{ __('Add for') }} <span class="mono">{{ \App\Services\BillingService::money((float) ($opt->values['price'] ?? 0), false) }}</span></span>
                            </label>
                        @endif
                        @if($opt->description())<div class="help">{{ $opt->description() }}</div>@endif
                    </div>
                @endforeach

                @if($product->setup_fee > 0)
                    <dl class="kvlist">
                    <div class="kv" style="margin-top:6px"><dt>{{ __('Setup fee') }}</dt><dd>+ {{ \App\Services\BillingService::money((float) $product->setup_fee) }}</dd></div>
                    </dl>
                @endif

                <button class="btn block lg" type="submit" style="margin-top:16px">@include('partials.icon', ['name' => 'cart']) {{ __('Add to cart') }}</button>
                <p class="faint tiny" style="margin:10px 0 0;text-align:center">{{ __('Coupons are applied at checkout.') }}</p>

                <ul class="trust-list">
                    <li>@include('partials.icon', ['name' => 'lock']) {{ __('Secure checkout — we never see your card') }}</li>
                    <li>@include('partials.icon', ['name' => 'clock']) {{ __('Online in about 2 minutes') }}</li>
                </ul>
            </form>
        </aside>
    </div>

    @if($related->count())
        <section class="section flush" style="padding-top:20px">
            <div class="between" style="margin-bottom:18px">
                <h2 style="margin:0">{{ __('More plans') }}</h2>
                <a class="btn ghost sm" href="{{ route('shop.index') }}">{{ __('Browse all') }}</a>
            </div>
            <div class="grid">
                @foreach($related as $item)
                    <a class="card product-card lift" href="{{ route('shop.show', $item->slug) }}">
                        <div class="pc-media">
                            @if($item->imageUrl())
                                <img class="pimg" src="{{ $item->imageUrl() }}" alt="{{ $item->name() }}" loading="lazy">
                            @else
                                <div class="pimg-fallback" aria-hidden="true">{{ mb_substr($item->name(), 0, 1) }}</div>
                            @endif
                        </div>
                        <div class="pc-body">
                            <h3>{{ $item->name() }}</h3>
                            <div class="pc-foot" style="padding-top:0">
                                <div class="pc-price">{{ \App\Services\BillingService::money((float) ($item->prices->first()?->price ?? 0), false) }} <small>{{ $displayCode }}</small></div>
                                <span class="btn ghost sm">{{ __('View') }}</span>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</section>
<script>
(function () {
    var form = document.getElementById('orderform');
    var out = document.getElementById('liveprice');
    if (!form || !out) return;
    var update = function () {
        var cycle = form.querySelector('input[name="cycle"]:checked');
        var total = cycle ? parseFloat(cycle.dataset.raw || '0') : 0;
        form.querySelectorAll('[data-opt]').forEach(function (el) {
            if (el.tagName === 'SELECT') {
                var opt = el.options[el.selectedIndex];
                total += opt ? parseFloat(opt.dataset.price || '0') : 0;
            } else if (el.type === 'checkbox') {
                if (el.checked) total += parseFloat(el.dataset.price || '0');
            } else if (el.type === 'number') {
                var qty = Math.max(0, parseInt(el.value || '0', 10) || 0);
                total += qty * parseFloat(el.dataset.unitPrice || '0');
            }
        });
        out.textContent = total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    form.addEventListener('change', update);
    form.addEventListener('input', update);
    update();
})();
</script>
@endsection
