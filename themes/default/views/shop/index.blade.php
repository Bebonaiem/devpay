@extends('layout')

@section('title', __('Shop'))

@section('content')
<section class="section" style="padding-top:34px">
    <div class="sec-head" data-reveal>
        <div class="kicker">{{ __('Shop') }}</div>
        <h1>{{ __('Every plan, same promise: online in minutes.') }}</h1>
        <p class="mut">{{ __('Transparent specs. No overselling. Upgrade path on every tier.') }}</p>
    </div>
    <form method="GET" action="{{ route('shop.index') }}" class="searchbar" data-reveal>
        @if(request('category'))<input type="hidden" name="category" value="{{ request('category') }}">@endif
        <input class="in" type="search" name="q" value="{{ $q }}" placeholder="{{ __('Search plans…') }}">
        <button class="btn dark" type="submit">{{ __('Search') }}</button>
    </form>
    @if($categories->count())
        <div class="strip" data-reveal>
            <a class="chip" href="{{ route('shop.index', ['q' => $q]) }}" style="{{ !$category ? 'border-color:var(--amb);color:var(--amb)' : '' }}">{{ __('All') }}</a>
            @foreach($categories as $cat)
                <a class="chip" href="{{ route('shop.index', ['category' => $cat->slug, 'q' => $q]) }}" style="{{ $category && $category->id === $cat->id ? 'border-color:var(--amb);color:var(--amb)' : '' }}">{{ $cat->name() }}</a>
            @endforeach
        </div>
    @endif
    <div class="grid">
        @forelse($products as $product)
            <article class="card lift" data-reveal>
                @if($product->imageUrl())
                    <div class="pimg-wrap"><img class="pimg" src="{{ $product->imageUrl() }}" alt="{{ $product->name() }}" loading="lazy"></div>
                @else
                    <div class="pimg-fallback" aria-hidden="true">{{ mb_substr($product->name(), 0, 1) }}</div>
                @endif
                <div class="kicker">{{ $product->server_type !== 'none' ? __('Game server') : __('Service') }}</div>
                <h3 style="font-size:1.3rem">{{ $product->name() }}</h3>
                <p class="mut" style="font-size:.9rem">{{ \Illuminate\Support\Str::limit($product->description(), 110) }}</p>
                <dl class="spec">
                    <div><dt>RAM</dt><dd>{{ $product->settings['memory'] ?? '—' }} MB</dd></div>
                    <div><dt>CPU</dt><dd>{{ $product->settings['cpu'] ?? '—' }}%</dd></div>
                    <div><dt>Disk</dt><dd>{{ $product->settings['disk'] ?? '—' }} MB</dd></div>
                    <div><dt>{{ __('Backups') }}</dt><dd>{{ $product->settings['backups'] ?? 0 }}</dd></div>
                </dl>
                <p class="mono" style="font-size:.85rem">
                    @foreach($product->prices as $price)
                        {{ \App\Services\BillingService::cycleLabel($price->cycle) }} <b>{{ \App\Services\BillingService::money((float) $price->price) }}</b>{{ !$loop->last ? ' · ' : '' }}
                    @endforeach
                </p>
                <a class="btn ghost block" href="{{ route('shop.show', $product->slug) }}">{{ __('Order now') }}</a>
            </article>
        @empty
            <div class="card" style="grid-column:1/-1">
                <div class="empty">
                    <div style="margin-bottom:6px">@include('partials.icon', ['name' => 'basket', 'class' => 'eico-lg'])</div>
                    <h3>{{ __('No plans found.') }}</h3>
                    <p class="mut">{{ __('Try a different search or category.') }}</p>
                </div>
            </div>
        @endforelse
    </div>
    <div style="margin-top:20px">{{ $products->links() }}</div>
</section>
@endsection
