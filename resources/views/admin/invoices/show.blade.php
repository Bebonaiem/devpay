@extends('admin.layout')
@section('title', __('Invoice').' '.$invoice->displayNumber())
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.invoices.index') }}">{{ __('Invoices') }}</a> / {{ $invoice->displayNumber() }}</div>
        <h1>{{ __('Invoice') }} <span class="mono">{{ $invoice->displayNumber() }}</span> <span class="badge {{ $invoice->status }}">{{ __($invoice->status) }}</span></h1>
        <p class="sub">{{ $invoice->user->name }} ({{ $invoice->user->email }}) · {{ __('Due') }} {{ $invoice->due_date?->format('Y-m-d') ?? '—' }} · {{ $invoice->gateway ?? '—' }}</p>
    </div>
    <div class="actions">
        @if($invoice->isPayable())
            @role('admin|accountant')<form class="inline" method="POST" action="{{ route('admin.invoices.mark-paid', $invoice) }}">@csrf<button class="btn ok">{{ __('Mark paid') }}</button></form>@endrole
            @role('admin|accountant')<form class="inline" method="POST" action="{{ route('admin.invoices.cancel', $invoice) }}">@csrf<button class="btn danger">{{ __('Cancel') }}</button></form>@endrole
        @elseif($invoice->status === 'paid' && in_array($invoice->gateway, ['stripe', 'paypal'], true))
            @role('admin|accountant')<form class="inline" method="POST" action="{{ route('admin.invoices.refund', $invoice) }}" onsubmit="return confirm('{{ __('Refund the full amount via :gateway?', ['gateway' => ucfirst($invoice->gateway)]) }}')">@csrf<button class="btn danger">{{ __('Refund via :gateway', ['gateway' => ucfirst($invoice->gateway)]) }}</button></form>@endrole
        @endif
    </div>
</div>
<dl class="def">
    <div><dt>{{ __('Subtotal') }}</dt><dd class="mono">{{ $invoice->subtotal }} {{ $invoice->currency }}</dd></div>
    <div><dt>{{ __('Setup fee') }}</dt><dd class="mono">{{ $invoice->setup_fee }} {{ $invoice->currency }}</dd></div>
    <div><dt>{{ __('Discount') }}</dt><dd class="mono">−{{ $invoice->discount }} {{ $invoice->currency }}</dd></div>
    <div><dt>{{ __('Tax') }}</dt><dd class="mono">{{ $invoice->tax }} {{ $invoice->currency }}</dd></div>
    <div><dt>{{ __('Total') }}</dt><dd class="mono">{{ $invoice->total }} {{ $invoice->currency }}</dd></div>
    <div><dt>{{ __('Paid at') }}</dt><dd class="mono">{{ $invoice->paid_at?->format('Y-m-d H:i') ?? '—' }}</dd></div>
</dl>
<div class="card flat">
    <h2>{{ __('Payments') }}</h2>
    <table>
        <thead><tr><th scope="col">{{ __('Gateway') }}</th><th scope="col">{{ __('Transaction') }}</th><th scope="col">{{ __('Amount') }}</th><th scope="col">{{ __('Status') }}</th></tr></thead><tbody>
        @forelse($invoice->payments as $p)
            <tr><td>{{ $p->gateway }}</td><td class="mono">{{ $p->txn_id }}</td><td class="mono">{{ $p->amount }} {{ $p->currency ?? $invoice->currency }}</td><td><span class="badge">{{ __($p->status) }}</span></td></tr>
        @empty
            <tr><td colspan="4"><div class="empty">@include('admin.partials.icon', ['name' => 'card']){{ __('No payments recorded yet.') }}</div></td></tr>
        @endforelse
    </tbody></table>
</div>
@endsection
