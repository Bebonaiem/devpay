@extends('account')

@section('title', __('Orders'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Orders') }}</div>
            <h1>{{ __('Order history.') }}</h1>
            <p class="sub">{{ __('Every purchase you have placed, linked to its invoice.') }}</p>
        </div>
    </div>

    <div class="stat-grid" style="margin-bottom:22px">
        <div class="stat accent">
            <div class="s-label">{{ __('Orders') }}</div>
            <div class="s-value">{{ $stats['all'] }}</div>
            <div class="s-sub">{{ __('all time') }}</div>
        </div>
        <div class="stat ok">
            <div class="s-label">{{ __('Spent') }}</div>
            <div class="s-value">{{ \App\Services\BillingService::money((float) $stats['paid']) }}</div>
            <div class="s-sub">{{ trans_choice('{1} :n paid order|[2,*] :n paid orders', $stats['paid_count'], ['n' => $stats['paid_count']]) }}</div>
        </div>
        <div class="stat {{ $stats['open'] > 0 ? 'accent' : '' }}">
            <div class="s-label">{{ __('Open') }}</div>
            <div class="s-value">{{ $stats['open'] }}</div>
            <div class="s-sub">{{ __('waiting for payment') }}</div>
        </div>
    </div>

    <div class="between" style="margin-bottom:16px">
        <nav class="tabs" aria-label="{{ __('Filter') }}" style="margin-bottom:0;border-bottom:0">
            <a class="{{ $filter === 'all' ? 'on' : '' }}" href="{{ route('orders.index') }}">{{ __('All') }} <span class="faint">{{ $stats['all'] }}</span></a>
            <a class="{{ $filter === 'pending' ? 'on' : '' }}" href="{{ route('orders.index', ['status' => 'pending']) }}">{{ __('Pending') }} <span class="faint">{{ $stats['open'] }}</span></a>
            <a class="{{ $filter === 'paid' ? 'on' : '' }}" href="{{ route('orders.index', ['status' => 'paid']) }}">{{ __('Paid') }} <span class="faint">{{ $stats['paid_count'] }}</span></a>
            <a class="{{ $filter === 'cancelled' ? 'on' : '' }}" href="{{ route('orders.index', ['status' => 'cancelled']) }}">{{ __('Cancelled') }} <span class="faint">{{ $stats['cancelled_count'] }}</span></a>
        </nav>
    </div>

    @if($orders->count())
        <div class="bill-list" data-reveal>
            @foreach($orders as $order)
                <div class="bill-row order-row">
                    <div class="order-thumbs" aria-hidden="true">
                        @foreach($order->items->take(2) as $item)
                            <span class="li-thumb" style="width:40px;height:40px;font-size:.95rem">
                                @if($item->product?->imageUrl())
                                    <img src="{{ $item->product->imageUrl() }}" alt="">
                                @else
                                    {{ mb_substr($item->product?->name() ?? '?', 0, 1) }}
                                @endif
                            </span>
                        @endforeach
                        @if($order->items->count() > 2)
                            <span class="li-thumb" style="width:40px;height:40px;font-size:.74rem">+{{ $order->items->count() - 2 }}</span>
                        @endif
                    </div>

                    <div class="bill-main">
                        <a class="bill-title" href="{{ route('orders.show', $order) }}">{{ __('Order') }} #{{ $order->id }}</a>
                        <div class="bill-meta">
                            @foreach($order->items->take(2) as $item)
                                <span>{{ $item->product?->name() ?? '—' }} <span class="faint">({{ \App\Services\BillingService::cycleLabel($item->cycle) }})</span></span>
                            @endforeach
                            @if($order->items->count() > 2)
                                <span>· +{{ $order->items->count() - 2 }}</span>
                            @endif
                            <span>· {{ $order->created_at->format('Y-m-d') }}</span>
                        </div>
                    </div>

                    <div class="bill-amount">
                        <span class="mono">{{ \App\Services\BillingService::moneyIn((float) $order->total, (string) $order->currency) }}</span>
                    </div>

                    <div class="bill-status">
                        <span class="pill {{ $order->status === 'paid' ? 'ok' : ($order->status === 'cancelled' ? 'bad' : 'warn') }}">{{ __(ucfirst($order->status)) }}</span>
                    </div>

                    <div class="bill-actions">
                        @if($order->invoices->first()?->isPayable())
                            <a class="btn sm" href="{{ route('invoices.show', $order->invoices->first()) }}">{{ __('Pay') }}</a>
                        @endif
                        <a class="btn dark sm" href="{{ route('orders.show', $order) }}">{{ __('View') }}</a>
                    </div>
                </div>
            @endforeach
        </div>

        {{ $orders->links() }}
    @else
        <div class="empty-state" data-reveal>
            <span class="es-ico">@include('partials.icon', ['name' => 'basket'])</span>
            @if($filter === 'all')
                <h2>{{ __('Nothing here yet.') }}</h2>
                <p>{{ __('Your orders will appear here as soon as you check out.') }}</p>
                <div class="es-actions"><a class="btn" href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a></div>
            @else
                <h3>{{ __('No :status orders.', ['status' => __($filter)]) }}</h3>
                <p>{{ __('Try another filter — the rest of your history is right here.') }}</p>
                <div class="es-actions"><a class="btn ghost" href="{{ route('orders.index') }}">{{ __('Show all orders') }}</a></div>
            @endif
        </div>
    @endif
</section>
@endsection
