@extends('account')

@section('title', __('Invoices'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Invoices') }}</div>
            <h1>{{ __('What you owe, what you paid.') }}</h1>
            <p class="sub">{{ __('Unpaid rows have a Pay button. Paid rows keep their receipt.') }}</p>
        </div>
        <div class="ph-actions">
            <a class="btn ghost" href="{{ route('invoices.export') }}">{{ __('Export CSV') }}</a>
        </div>
    </div>

    <div class="stat-grid" style="margin-bottom:22px">
        <div class="stat accent">
            <div class="s-label">{{ __('Outstanding') }}</div>
            <div class="s-value">{{ \App\Services\BillingService::money($stats['open']) }}</div>
            <div class="s-sub">{{ trans_choice('{0} Nothing due|{1} :n invoice|[2,*] :n invoices', $stats['unpaid'], ['n' => $stats['unpaid']]) }}</div>
        </div>
        <div class="stat ok">
            <div class="s-label">{{ __('Paid to date') }}</div>
            <div class="s-value">{{ \App\Services\BillingService::money($stats['paid']) }}</div>
            <div class="s-sub">{{ trans_choice('{1} :n receipt|[2,*] :n receipts', $stats['paid_count'], ['n' => $stats['paid_count']]) }}</div>
        </div>
        <div class="stat">
            <div class="s-label">{{ __('Invoices') }}</div>
            <div class="s-value">{{ $stats['all'] }}</div>
            <div class="s-sub">{{ __('all time') }}</div>
        </div>
    </div>

    <div class="between" style="margin-bottom:16px">
        <nav class="tabs" aria-label="{{ __('Filter') }}" style="margin-bottom:0;border-bottom:0">
            <a class="{{ $filter === 'all' ? 'on' : '' }}" href="{{ route('invoices.index') }}">{{ __('All') }} <span class="faint">{{ $stats['all'] }}</span></a>
            <a class="{{ $filter === 'unpaid' ? 'on' : '' }}" href="{{ route('invoices.index', ['status' => 'unpaid']) }}">{{ __('Unpaid') }} <span class="faint">{{ $stats['unpaid'] }}</span></a>
            <a class="{{ $filter === 'paid' ? 'on' : '' }}" href="{{ route('invoices.index', ['status' => 'paid']) }}">{{ __('Paid') }} <span class="faint">{{ $stats['paid_count'] }}</span></a>
        </nav>
    </div>

    @if($invoices->count())
        <div class="bill-list" data-reveal>
            @foreach($invoices as $invoice)
                <div class="bill-row">
                    <span class="bill-ico {{ $invoice->status }}" aria-hidden="true">@include('partials.icon', ['name' => $invoice->status === 'paid' ? 'check-circle' : ($invoice->status === 'overdue' ? 'alert' : ($invoice->status === 'pending' ? 'clock' : 'card'))])</span>

                    <div class="bill-main">
                        <a class="bill-title" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->displayNumber() }}</a>
                        <div class="bill-meta">
                            <span class="pill sm">{{ __(ucfirst($invoice->type)) }}</span>
                            <span>{{ __('Issued') }} {{ $invoice->created_at->format('Y-m-d') }}</span>
                            @if($invoice->due_date)
                                <span>· {{ __('Due') }} {{ $invoice->due_date->format('Y-m-d') }}</span>
                            @endif
                            @if($invoice->order_id)
                                <span>· {{ __('Order') }} <a class="mono" dir="ltr" href="{{ route('orders.show', $invoice->order_id) }}">#{{ $invoice->order_id }}</a></span>
                            @endif
                        </div>
                    </div>

                    <div class="bill-amount">
                        <span class="mono">{{ \App\Services\BillingService::moneyIn((float) $invoice->total, (string) $invoice->currency) }}</span>
                    </div>

                    <div class="bill-status">
                        <span class="pill {{ $invoice->status === 'paid' ? 'ok' : ($invoice->isPayable() ? ($invoice->status === 'overdue' ? 'bad' : 'warn') : '') }}">{{ __(ucfirst($invoice->status)) }}</span>
                    </div>

                    <div class="bill-actions">
                        <a class="btn ghost sm icon" href="{{ route('invoices.pdf', $invoice) }}" aria-label="{{ __('Download PDF') }}" title="{{ __('Download PDF') }}">@include('partials.icon', ['name' => 'download'])</a>
                        <a class="btn {{ $invoice->isPayable() ? '' : 'dark' }} sm" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->isPayable() ? __('Pay') : __('View') }}</a>
                    </div>
                </div>
            @endforeach
        </div>

        {{ $invoices->links() }}
    @else
        <div class="empty-state" data-reveal>
            <span class="es-ico">@include('partials.icon', ['name' => 'card'])</span>
            @if($filter === 'all')
                <h2>{{ __('Nothing here yet.') }}</h2>
                <p>{{ __('Once you order a plan, every invoice and receipt lands here.') }}</p>
                <div class="es-actions">
                    <a class="btn" href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a>
                </div>
            @else
                <h3>{{ $filter === 'paid' ? __('No paid invoices yet.') : __('Nothing unpaid — nice.') }}</h3>
                <p>{{ $filter === 'paid' ? __('Receipts appear here after your first payment.') : __('Every invoice on your account is settled.') }}</p>
                <div class="es-actions">
                    <a class="btn ghost" href="{{ route('invoices.index') }}">{{ __('Show all invoices') }}</a>
                </div>
            @endif
        </div>
    @endif
</section>
@endsection
