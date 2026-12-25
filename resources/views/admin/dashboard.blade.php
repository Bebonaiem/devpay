@extends('admin.layout')
@section('title', __('Dashboard'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Dashboard') }}</div>
        <h1>{{ __('Good :time, Admin', ['time' => now()->hour < 12 ? __('morning') : (now()->hour < 18 ? __('afternoon') : __('evening'))]) }}</h1>
        <p class="sub">{{ __('Money in, servers out — here is the pulse of your hosting business.') }}</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('admin.invoices.index') }}">{{ __('Review invoices') }}</a>
        @role('admin')<a class="btn" href="{{ route('admin.products.create') }}">+ {{ __('New product') }}</a>@endrole
    </div>
</div>

@if(($announcements ?? collect())->isNotEmpty())
    <div class="card">
        <h2>{{ __('Announcements') }}</h2>
        @foreach($announcements as $ann)
            <div class="list-row" style="padding:8px 0">
                <span class="led {{ $ann->type === 'danger' ? 'bad' : 'ok' }}"></span>
                <div class="lr-main">
                    <div class="lr-title" style="font-size:.9rem">{{ $ann->title() }}</div>
                    @if($ann->body())<div class="lr-sub">{{ $ann->body() }}</div>@endif
                </div>
            </div>
        @endforeach
    </div>
@endif

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Lifetime revenue') }} ({{ \App\Models\Currency::baseCode() }})</div><div class="val">{{ number_format($stats['revenue'], 0) }}</div><div class="hint">{{ __('paid invoices total') }}</div></div>
    <div class="kpi warn"><div class="lbl">{{ __('Pending invoices') }}</div><div class="val">{{ $stats['pending_invoices'] }}</div><div class="hint">{{ __('awaiting payment') }}</div></div>
    <div class="kpi bad"><div class="lbl">{{ __('Overdue') }}</div><div class="val">{{ $stats['overdue'] }}</div><div class="hint">{{ __('needs chasing') }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Active services') }}</div><div class="val">{{ $stats['services_active'] }}</div><div class="hint">{{ __(':n suspended', ['n' => $stats['services_suspended']]) }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Orders') }}</div><div class="val">{{ $stats['orders'] }}</div><div class="hint">{{ __('all time') }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Clients') }}</div><div class="val">{{ $stats['clients'] }}</div><div class="hint">{{ __(':n open tickets', ['n' => $stats['open_tickets']]) }}</div></div>
</div>

@if(! empty($monthlyRevenue))
    @php($maxRev = max(1, collect($monthlyRevenue)->max('total')))
    <div class="card">
        <h2>{{ __('Revenue (last 6 months)') }} ({{ \App\Models\Currency::baseCode() }})</h2>
        <div style="display:grid;grid-template-columns:repeat(6,1fr);gap:14px;align-items:end;height:140px;padding-top:14px">
            @foreach($monthlyRevenue as $m)
                @php($pct = max(6, (int) round(($m['total'] / $maxRev) * 100)))
                <div style="display:flex;flex-direction:column;align-items:center;gap:6px;height:100%;justify-content:flex-end">
                    <small class="mono mut" style="font-size:.72rem">{{ number_format($m['total'], 0) }}</small>
                    <div style="width:100%;max-width:44px;height:{{ $pct }}%;background:linear-gradient(180deg,var(--amb2),var(--amb));border-radius:7px 7px 3px 3px;box-shadow:0 4px 14px rgba(245,165,36,.22)"></div>
                    <small class="mono mut" style="font-size:.72rem">{{ $m['label'] }}</small>
                </div>
            @endforeach
        </div>
    </div>
@endif

<div class="grid2">
    <div class="card flat">
        <h2>{{ __('Latest invoices') }}</h2>
        <table>
            <thead><tr><th scope="col" id="inv-num">#</th><th scope="col" id="inv-client">{{ __('Client') }}</th><th scope="col" id="inv-total">{{ __('Total') }}</th><th scope="col" id="inv-status">{{ __('Status') }}</th><th scope="col" id="inv-actions">{{ __('Actions') }}</th></tr></thead>
            <tbody>
            @foreach($recentInvoices as $inv)
                <tr>
                    <td class="mono" headers="inv-num">#{{ $inv->id }}</td>
                    <td class="rowlink" headers="inv-client"><a href="{{ route('admin.users.show', $inv->user) }}">{{ $inv->user->name }}</a></td>
                    <td class="mono" headers="inv-total">{{ $inv->total }} {{ $inv->currency }}</td>
                    <td headers="inv-status"><span class="badge {{ $inv->status }}">{{ __($inv->status) }}</span></td>
                    <td headers="inv-actions"><a href="{{ route('admin.invoices.show', $inv) }}">{{ __('Open') }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="card flat">
        <h2>{{ __('Latest orders') }}</h2>
        <table>
            <thead><tr><th scope="col" id="ord-num">#</th><th scope="col" id="ord-client">{{ __('Client') }}</th><th scope="col" id="ord-total">{{ __('Total') }}</th><th scope="col" id="ord-status">{{ __('Status') }}</th><th scope="col" id="ord-actions">{{ __('Actions') }}</th></tr></thead>
            <tbody>
            @foreach($recentOrders as $order)
                <tr>
                    <td class="mono" headers="ord-num">#{{ $order->id }}</td>
                    <td class="rowlink" headers="ord-client"><a href="{{ route('admin.users.show', $order->user) }}">{{ $order->user->name }}</a></td>
                    <td class="mono" headers="ord-total">{{ $order->total }} {{ $order->currency }}</td>
                    <td headers="ord-status"><span class="badge {{ $order->status }}">{{ __($order->status) }}</span></td>
                    <td headers="ord-actions"><a href="{{ route('admin.orders.show', $order) }}">{{ __('Open') }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
