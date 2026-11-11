@extends('layout')

@section('title', __('Cart'))

@section('content')
<section class="section" style="padding-top:34px">
    <div class="kicker">{{ __('Cart') }}</div>
    <h1>{{ __('Almost playing.') }}</h1>
    <div class="card" style="margin-top:20px">
        @forelse($items as $i => $row)
            <div class="svc">
                <div class="stepn" style="margin:0">{{ $i + 1 }}</div>
                <div class="grow">
                    <div class="nm">{{ $row['product']->name() }}</div>
                    <div class="sub">{{ \App\Services\BillingService::cycleLabel($row['line']['cycle']) }}</div>
                    @foreach(($row['options'] ?? []) as $opt)
                        <div class="sub">+ {{ $opt['label'] }}: {{ $opt['value'] }} (<span class="mono">{{ \App\Services\BillingService::money((float) $opt['price']) }}</span>)</div>
                    @endforeach
                </div>
                <span class="mono" style="font-size:1.05rem">{{ \App\Services\BillingService::money((float) ($row['product']->priceFor($row['line']['cycle'])?->price ?? 0)) }}</span>
                <form method="POST" action="{{ route('cart.remove', $i) }}">@csrf @method('DELETE')
                    <button class="btn danger sm" type="submit">{{ __('Remove') }}</button>
                </form>
            </div>
        @empty
            <div class="empty" style="text-align:center;padding:30px;color:var(--dim)">
                <div style="margin-bottom:6px">@include('partials.icon', ['name' => 'basket', 'class' => 'eico-lg'])</div>
                <p>{{ __('Your cart is empty.') }} <a href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a></p>
            </div>
        @endforelse
    </div>

    @if(count($items))
        <div class="card">
            <form method="POST" action="{{ route('cart.coupon') }}" class="frow">
                @csrf
                <input class="in mono" type="text" name="code" value="{{ session('coupon') }}" placeholder="SAVE10" style="text-transform:uppercase">
                <button class="btn dark" type="submit" style="white-space:nowrap">{{ __('Apply') }}</button>
            </form>
            @if(session('coupon'))<p class="mut" style="font-size:.85rem;margin:8px 0 0">{{ __('Coupon applied.') }} <span class="mono">{{ session('coupon') }}</span></p>@endif
        </div>
        <a class="btn block lg" href="{{ route('checkout.index') }}">{{ __('Checkout') }} →</a>
    @endif
</section>
@endsection
