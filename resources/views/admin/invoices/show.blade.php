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
        @role('admin|accountant')<a class="btn secondary" href="{{ route('invoices.pdf', $invoice) }}">{{ __('Download PDF') }}</a>@endrole
        @role('admin|accountant')<form class="inline" method="POST" action="{{ route('admin.invoices.resend-email', $invoice) }}" data-submit-loading>@csrf<button class="btn secondary" type="submit">{{ __('Resend email') }}</button></form>@endrole
        @if($invoice->isPayable())
            @role('admin|accountant')<form class="inline" method="POST" action="{{ route('admin.invoices.mark-paid', $invoice) }}">@csrf<button class="btn ok" type="submit">{{ __('Mark paid') }}</button></form>@endrole
            @role('admin|accountant')<form class="inline" method="POST" action="{{ route('admin.invoices.extend-due-date', $invoice) }}" data-submit-loading>@csrf<input type="number" name="days" value="7" min="1" max="3650" required style="width:76px;margin:0" aria-label="{{ __('Days') }}"><button class="btn secondary" type="submit">{{ __('Extend due date') }}</button></form>@endrole
            @role('admin|accountant')<form class="inline" method="POST" action="{{ route('admin.invoices.cancel', $invoice) }}">@csrf<button class="btn danger" type="submit">{{ __('Cancel') }}</button></form>@endrole
        @elseif($invoice->status === 'paid' && in_array($invoice->gateway, ['stripe', 'paypal'], true))
            @role('admin|accountant')<form class="inline" method="POST" action="{{ route('admin.invoices.refund', $invoice) }}" data-confirm="{{ __('Refund the full amount via :gateway?', ['gateway' => ucfirst($invoice->gateway)]) }}">@csrf<button class="btn danger" type="submit">{{ __('Refund via :gateway', ['gateway' => ucfirst($invoice->gateway)]) }}</button></form>@endrole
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
@if(! empty($invoice->meta['manual_claim']['claimed_at'] ?? null))
    <div class="card">
        <h2>{{ __('Manual payment claim') }}</h2>
        <dl class="def" style="margin-bottom:0">
            <div><dt>{{ __('Claimed at') }}</dt><dd class="mono">{{ \Illuminate\Support\Carbon::parse($invoice->meta['manual_claim']['claimed_at'])->format('Y-m-d H:i') }}</dd></div>
            <div><dt>{{ __('Transfer reference') }}</dt><dd class="mono">{{ $invoice->meta['manual_claim']['reference'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Proof of transfer') }}</dt><dd>@if(! empty($invoice->meta['manual_claim']['proof_path']))<a href="{{ route('admin.invoices.proof', $invoice) }}">{{ __('Download proof') }} ({{ $invoice->meta['manual_claim']['proof_name'] ?? 'proof' }})</a>@else — @endif</dd></div>
            <div><dt>{{ __('Gateway') }}</dt><dd>{{ $invoice->gateway ?? '—' }}</dd></div>
        </dl>
    </div>
@endif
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
