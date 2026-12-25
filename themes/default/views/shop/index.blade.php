@extends('layout')

@section('title', __('Shop'))

@section('content')
<section class="section" style="padding-top:36px">
    <div class="page-head" data-reveal>
        <div class="ph-main">
            <div class="kicker">{{ __('Shop') }}</div>
            <h1>{{ __('Every plan, same promise: online in minutes.') }}</h1>
            <p class="sub">{{ __('Transparent specs. No overselling. Upgrade path on every tier.') }}</p>
        </div>
        <div class="ph-actions">
            <span class="pill info">{{ trans_choice('{0} No plans|{1} :n plan|[2,*] :n plans', $products->total(), ['n' => $products->total()]) }}</span>
        </div>
    </div>

    <form method="GET" action="{{ route('shop.index') }}" class="toolbar" role="search" data-reveal style="margin-top:4px">
        @if($category)<input type="hidden" name="category" value="{{ $category->slug }}">@endif
        <div class="in-wrap grow" style="max-width:420px">
            @include('partials.icon', ['name' => 'search'])
            <input class="in" type="search" name="q" value="{{ $q }}" placeholder="{{ __('Search plans…') }}" aria-label="{{ __('Search plans…') }}">
        </div>
        <label class="sr-only" for="sort">{{ __('Sort by') }}</label>
        <select class="in" id="sort" name="sort" onchange="this.form.submit()" style="max-width:220px">
            <option value="featured" @selected($sort === 'featured')>{{ __('Featured') }}</option>
            <option value="price_asc" @selected($sort === 'price_asc')>{{ __('Price: low to high') }}</option>
            <option value="price_desc" @selected($sort === 'price_desc')>{{ __('Price: high to low') }}</option>
            <option value="newest" @selected($sort === 'newest')>{{ __('Newest') }}</option>
        </select>
        <button class="btn dark" type="submit">{{ __('Search') }}</button>
    </form>

    @if($categories->count())
        <div class="strip" data-reveal>
            <a class="chip {{ ! $category ? 'on' : '' }}" href="{{ route('shop.index', array_filter(['q' => $q, 'sort' => $sort !== 'featured' ? $sort : null])) }}">{{ __('All') }}</a>
            @foreach($categories as $cat)
                <a class="chip {{ $category && $category->id === $cat->id ? 'on' : '' }}" href="{{ route('shop.index', array_filter(['category' => $cat->slug, 'q' => $q, 'sort' => $sort !== 'featured' ? $sort : null])) }}">{{ $cat->name() }}</a>
            @endforeach
        </div>
    @endif

    <div class="grid" style="margin-top:22px">
        @forelse($products as $product)
            @php
                $minPrice = $product->prices->sortBy('price')->first();
                $from = $minPrice?->price ?? $product->from_price;
                $fromCycle = $minPrice?->cycle ?? 'monthly';
            @endphp
            <a class="card product-card lift" href="{{ route('shop.show', $product->slug) }}" data-reveal>
                <div class="pc-media">
                    @if($product->imageUrl())
                        <img class="pimg" src="{{ $product->imageUrl() }}" alt="{{ $product->name() }}" loading="lazy">
                    @else
                        <div class="pimg-fallback" aria-hidden="true">{{ mb_substr($product->name(), 0, 1) }}</div>
                    @endif
                    @if($product->category)
                        <span class="pc-flag">{{ $product->category->name() }}</span>
                    @endif
                </div>
                <div class="pc-body">
                    <div class="pc-top">
                        <h2>{{ $product->name() }}</h2>
                    </div>
                    <p class="pc-desc">{{ \Illuminate\Support\Str::limit($product->description(), 105) }}</p>
                    <div class="pc-specs">
                        @if(! empty($product->settings['memory']))
                            <span class="pc-chip">RAM {{ $product->settings['memory'] }} MB</span>
                        @endif
                        @if(! empty($product->settings['cpu']))
                            <span class="pc-chip">CPU {{ $product->settings['cpu'] }}%</span>
                        @endif
                        @if(! empty($product->settings['disk']))
                            <span class="pc-chip">SSD {{ $product->settings['disk'] }} MB</span>
                        @endif
                        @if(! empty($product->settings['backups']))
                            <span class="pc-chip">{{ __('Backups') }} {{ $product->settings['backups'] }}</span>
                        @endif
                    </div>
                    <div class="pc-foot">
                        <div class="pc-price">
                            @if($from !== null)
                                <span class="faint tiny" style="font-family:var(--sans);font-weight:600;display:block;letter-spacing:.06em;text-transform:uppercase">{{ __('From') }}</span>
                                {{ \App\Services\BillingService::money((float) $from, false) }}
                                <small>{{ \App\Models\Currency::resolveDisplayCode() }} / {{ \App\Services\BillingService::cycleLabel($fromCycle) }}</small>
                            @else
                                <span class="faint">—</span>
                            @endif
                        </div>
                        <span class="btn ghost sm">{{ __('Order now') }} @include('partials.icon', ['name' => 'arrow-right'])</span>
                    </div>
                </div>
            </a>
        @empty
            <div style="grid-column:1/-1" data-reveal>
                <div class="empty-state">
                    <span class="es-ico">@include('partials.icon', ['name' => 'search'])</span>
                    <h2>{{ __('No plans found.') }}</h2>
                    <p>{{ __('Try a different search or category — or browse everything we host.') }}</p>
                    <div class="es-actions">
                        <a class="btn ghost" href="{{ route('shop.index') }}">{{ __('Clear filters') }}</a>
                    </div>
                </div>
            </div>
        @endforelse
    </div>

    @if($products->hasPages())
        <div>{{ $products->links() }}</div>
    @endif

    <div class="cta-band" data-reveal style="margin-top:40px">
        <div class="kicker" style="justify-content:center">{{ __('Not sure which plan?') }}</div>
        <h2>{{ __('Tell us how many players you host.') }}</h2>
        <p class="mut">{{ __('We will point you at the smallest plan that will not stutter.') }}</p>
        <a class="btn" href="{{ route('tickets.create') }}">{{ __('Ask support') }}</a>
    </div>
</section>
@endsection
