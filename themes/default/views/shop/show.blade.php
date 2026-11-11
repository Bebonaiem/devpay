@extends('layout')

@section('title', $product->name())

@section('content')
<section class="section" style="padding-top:34px">
    <p><a href="{{ route('shop.index') }}" class="mut">← {{ __('Shop') }}</a></p>
    <div class="hero-grid" style="margin-top:12px">
        <div>
            <div class="kicker">{{ $product->server_type !== 'none' ? __('Game server') : __('Service') }}</div>
            <h1>{{ $product->name() }}</h1>
            @if($product->imageUrl())
                <div class="pimg-wrap"><img class="pimg pimg-hero" src="{{ $product->imageUrl() }}" alt="{{ $product->name() }}"></div>
            @endif
            <p class="mut">{{ $product->description() }}</p>
            <dl class="spec" style="max-width:28rem">
                <div><dt>RAM</dt><dd>{{ $product->settings['memory'] ?? '—' }} MB</dd></div>
                <div><dt>Swap</dt><dd>{{ $product->settings['swap'] ?? 0 }} MB</dd></div>
                <div><dt>CPU</dt><dd>{{ $product->settings['cpu'] ?? '—' }}%</dd></div>
                <div><dt>Disk</dt><dd>{{ $product->settings['disk'] ?? '—' }} MB</dd></div>
                <div><dt>{{ __('Databases') }}</dt><dd>{{ $product->settings['databases'] ?? 0 }}</dd></div>
                <div><dt>{{ __('Backups') }}</dt><dd>{{ $product->settings['backups'] ?? 0 }}</dd></div>
            </dl>
            <div class="strip">
                <span class="chip"><b style="color:var(--ok)">✓</b> {{ __('Instant provisioning') }}</span>
                <span class="chip"><b style="color:var(--ok)">✓</b> {{ __('Upgrade anytime') }}</span>
                <span class="chip"><b style="color:var(--ok)">✓</b> {{ __('Grace period included') }}</span>
            </div>
        </div>
        <div class="card hot">
            <span class="flag">{{ __('Configure') }}</span>
            <form method="POST" action="{{ route('cart.add', $product) }}" id="orderform">
                @csrf
                <label class="lbl">{{ __('Billing cycle') }}</label>
                <div class="seg" id="cycleseg">
                    @foreach($product->prices as $price)
                        <label><input type="radio" name="cycle" value="{{ $price->cycle }}" @checked($loop->first) data-price="{{ \App\Services\BillingService::money((float) $price->price, false) }}">{{ \App\Services\BillingService::cycleLabel($price->cycle) }}</label>
                    @endforeach
                </div>
                @if($product->server_type !== 'none')
                    <div class="field" style="margin-top:14px">
                        <label class="lbl" for="server_name">{{ __('Server name') }}</label>
                        <input class="in mono" type="text" id="server_name" name="server_name" maxlength="191" placeholder="survival-01">
                    </div>
                @endif
                @foreach($product->configOptions as $opt)
                    <div class="field" style="margin-top:14px">
                        <label class="lbl">{{ $opt->name() }}@if($opt->required) * @endif</label>
                        @if($opt->type === 'select')
                            <select class="in" name="options[{{ $loop->index }}][value]">
                                @if(!$opt->required)<option value="">—</option>@endif
                                @foreach(($opt->values ?? []) as $choice)
                                    <option value="{{ $choice['key'] }}">{{ $choice['label'] }}@if(($choice['price'] ?? 0) > 0) (+{{ \App\Services\BillingService::money((float) $choice['price'], false) }})@endif</option>
                                @endforeach
                            </select>
                            <input type="hidden" name="options[{{ $loop->index }}][option_id]" value="{{ $opt->id }}">
                        @elseif($opt->type === 'number')
                            <input class="in mono" type="number" name="options[{{ $loop->index }}][value]" min="{{ $opt->values['min'] ?? 0 }}" @if(($opt->values['max'] ?? 0) > 0) max="{{ $opt->values['max'] }}" @endif value="{{ $opt->values['min'] ?? 0 }}">
                            <input type="hidden" name="options[{{ $loop->index }}][option_id]" value="{{ $opt->id }}">
                            <small class="mut">{{ \App\Services\BillingService::money((float) ($opt->values['price_per_unit'] ?? 0), false) }} / {{ __('unit') }}</small>
                        @else
                            <label class="chip"><input type="hidden" name="options[{{ $loop->index }}][option_id]" value="{{ $opt->id }}"><input type="checkbox" name="options[{{ $loop->index }}][value]" value="1"> {{ __('Add for') }} {{ \App\Services\BillingService::money((float) ($opt->values['price'] ?? 0), false) }}</label>
                        @endif
                        @if($opt->description())<small class="mut">{{ $opt->description() }}</small>@endif
                    </div>
                @endforeach
                <div class="price"><span id="liveprice">{{ \App\Services\BillingService::money((float) ($product->prices->first()?->price ?? 0), false) }}</span> <small>{{ \App\Models\Currency::resolveDisplayCode() }}</small></div>
                @if($product->setup_fee > 0)
                    <p class="mut" style="font-size:.85rem">+ {{ __('Setup fee') }}: <span class="mono">{{ \App\Services\BillingService::money((float) $product->setup_fee) }}</span></p>
                @endif
                <button class="btn block lg" type="submit">{{ __('Add to cart') }}</button>
                <p class="mut" style="font-size:.8rem;margin:10px 0 0;text-align:center">{{ __('You can apply coupons at checkout.') }}</p>
            </form>
        </div>
    </div>
</section>
<script>
(function () {
    var seg = document.getElementById('cycleseg');
    var out = document.getElementById('liveprice');
    if (!seg || !out) return;
    seg.addEventListener('change', function (e) {
        if (e.target && e.target.dataset && e.target.dataset.price) out.textContent = e.target.dataset.price;
    });
})();
</script>
@endsection
