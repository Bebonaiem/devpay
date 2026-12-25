@extends('account')

@section('title', __('Order').' #'.$order->id)

@section('acc')
<section class="section" style="padding-top:24px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('orders.index') }}">{{ __('Orders') }}</a>
        <span class="sep">/</span>
        <span class="cur mono">#{{ $order->id }}</span>
    </nav>

    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Order') }}</div>
            <h1 class="mono" style="letter-spacing:-0.02em">#{{ $order->id }}</h1>
            <p class="sub">{{ $order->created_at->format('Y-m-d H:i') }}</p>
        </div>
        <div class="ph-actions">
            <span class="pill {{ $order->status === 'paid' ? 'ok' : ($order->status === 'cancelled' ? 'bad' : 'warn') }}">{{ __($order->status) }}</span>
        </div>
    </div>

    <div class="grid-2">
        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('Items') }}</h2></div>
            @foreach($order->items as $item)
                <div class="list-row">
                    <span class="li-thumb" aria-hidden="true" style="width:44px;height:44px;font-size:1rem">{{ mb_substr($item->product?->name() ?? '?', 0, 1) }}</span>
                    <div class="lr-main">
                        <div class="lr-title" style="font-size:.92rem">{{ $item->product?->name() ?? '—' }}</div>
                        <div class="lr-sub">{{ \App\Services\BillingService::cycleLabel($item->cycle) }}</div>
                    </div>
                    <span class="mono">{{ \App\Services\BillingService::moneyIn((float) $item->price, (string) $order->currency) }}</span>
                </div>
            @endforeach
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h2>{{ __('Summary') }}</h2></div>
            <dl class="kvlist">
            <div class="kv"><dt>{{ __('Subtotal') }}</dt><dd>{{ \App\Services\BillingService::moneyIn((float) $order->subtotal, (string) $order->currency) }}</dd></div>
            @if($order->setup_fee > 0)<div class="kv"><dt>{{ __('Setup fee') }}</dt><dd>{{ \App\Services\BillingService::moneyIn((float) $order->setup_fee, (string) $order->currency) }}</dd></div>@endif
            @if($order->discount > 0)<div class="kv"><dt>{{ __('Discount') }}</dt><dd style="color:var(--ok)">−{{ \App\Services\BillingService::moneyIn((float) $order->discount, (string) $order->currency) }}</dd></div>@endif
            @if($order->tax > 0)<div class="kv"><dt>{{ __('Tax') }}</dt><dd>{{ \App\Services\BillingService::moneyIn((float) $order->tax, (string) $order->currency) }}</dd></div>@endif
            </dl>
            <div class="total-row" style="border-top:1px solid var(--line2)">
                <span class="t-label">{{ __('Total') }}</span>
                <span class="t-value">{{ \App\Services\BillingService::moneyIn((float) $order->total, (string) $order->currency) }}</span>
            </div>

            @if($order->invoices->count())
                <div class="card-head" style="margin-top:18px"><h3>{{ __('Invoices') }}</h3></div>
                @foreach($order->invoices as $inv)
                    <div class="list-row" style="padding:10px 0">
                        <div class="lr-main">
                            <div class="lr-title mono" style="font-size:.86rem">{{ $inv->displayNumber() }}</div>
                            <div class="lr-sub">{{ __($inv->status) }}</div>
                        </div>
                        <a class="btn sm {{ $inv->isPayable() ? '' : 'dark' }}" href="{{ route('invoices.show', $inv) }}">{{ $inv->isPayable() ? __('Pay') : __('View') }}</a>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</section>
@endsection
