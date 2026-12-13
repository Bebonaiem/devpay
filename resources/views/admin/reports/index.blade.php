@extends('admin.layout')
@section('title', __('Reports'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Reports') }}</div>
        <h1>{{ __('Reports') }}</h1>
        <p class="sub">{{ __('Revenue, orders and fleet health — export anything to CSV.') }}</p>
    </div>
    <div class="actions">
        @foreach(['invoices' => __('Invoices'), 'orders' => __('Orders'), 'services' => __('Services'), 'users' => __('Clients'), 'payments' => __('Payments'), 'products' => __('Products')] as $key => $label)
            <a class="btn secondary" href="{{ route('admin.reports.export', $key) }}">↓ {{ $label }} CSV</a>
        @endforeach
    </div>
</div>

@php($base = \App\Models\Currency::baseCode())
<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Lifetime revenue') }} ({{ $base }})</div><div class="val">{{ number_format($totals['revenue'], 0) }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('This month') }} ({{ $base }})</div><div class="val">{{ number_format($totals['revenue_month'], 0) }}</div></div>
    <div class="kpi warn"><div class="lbl">{{ __('Outstanding') }} ({{ $base }})</div><div class="val">{{ number_format($totals['pending'], 0) }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Clients') }}</div><div class="val">{{ $totals['clients'] }}</div></div>
</div>

<div class="card">
    <h2>{{ __('Revenue — last 12 months') }}</h2>
    <div style="display:flex;align-items:flex-end;gap:6px;height:160px">
        @foreach($months as $month => $total)
            <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:6px" title="{{ $month }}: {{ $total }}">
                <div style="width:100%;background:var(--amb);border-radius:4px 4px 0 0;height:{{ max(3, $total / $maxMonth * 130) }}px;opacity:{{ $total > 0 ? 1 : 0.25 }}"></div>
                <small class="mut mono" style="font-size:.62rem">{{ substr($month, 5) }}</small>
            </div>
        @endforeach
    </div>
</div>

<div class="grid2">
    <div class="card flat">
        <h2>{{ __('Orders by status') }}</h2>
        <table>
            <thead><tr><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Count') }}</th></tr></thead><tbody>
            @foreach($ordersByStatus as $status => $count)
                <tr><td><span class="badge {{ $status }}">{{ $status }}</span></td><td class="mono">{{ $count }}</td></tr>
            @endforeach
        </tbody></table>
    </div>
    <div class="card flat">
        <h2>{{ __('Services by status') }}</h2>
        <table>
            <thead><tr><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Count') }}</th></tr></thead><tbody>
            @foreach($servicesByStatus as $status => $count)
                <tr><td><span class="badge {{ $status }}">{{ $status }}</span></td><td class="mono">{{ $count }}</td></tr>
            @endforeach
        </tbody></table>
    </div>
</div>

<div class="card flat">
    <h2>{{ __('Top products by active services') }}</h2>
    <table>
        <thead><tr><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Active services') }}</th></tr></thead><tbody>
        @foreach($topProducts as $product)
            <tr><td>{{ $product->name() }}</td><td class="mono">{{ $product->active_services_count }}</td></tr>
        @endforeach
    </tbody></table>
</div>
@endsection
