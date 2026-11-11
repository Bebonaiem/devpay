@extends('account')

@section('title', __('Invoice').' '.$invoice->displayNumber())

@section('content')
<section class="section" style="padding-top:30px">
    <p><a href="{{ route('invoices.index') }}" class="mut">← {{ __('Invoices') }}</a></p>
    <div class="doc" style="margin-top:12px" data-reveal>
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">
            <div>
                <div class="kicker" style="color:#9a6a00">{{ __('Invoice') }} {{ $invoice->displayNumber() }}</div>
                <p style="margin:0">{{ \App\Models\Setting::get('site.company_name', config('app.name')) }}</p>
                <p style="margin:0">{{ $invoice->created_at->format('Y-m-d') }} · {{ __('Due') }} {{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</p>
                @if($invoice->order_id)
                    <p style="margin:0" class="mut">{{ __('From order') }} <span class="mono">#{{ $invoice->order_id }}</span></p>
                @endif
            </div>
            <span class="stamp {{ $invoice->status }}">{{ $invoice->status }}</span>
        </div>
        <hr class="hr" style="border-color:#d8d2c4">
        <table class="tbl">
            <tbody>
                @php($invDual = \App\Services\BillingService::dual((float) $invoice->total))
                <tr><td>{{ __('Subtotal') }}</td><td style="text-align:end" class="mono">{{ \App\Services\BillingService::money((float) $invoice->subtotal) }}</td></tr>
                @if($invoice->setup_fee > 0)<tr><td>{{ __('Setup fee') }}</td><td style="text-align:end" class="mono">{{ \App\Services\BillingService::money((float) $invoice->setup_fee) }}</td></tr>@endif
                @if($invoice->discount > 0)<tr><td>{{ __('Discount') }}</td><td style="text-align:end" class="mono">−{{ \App\Services\BillingService::money((float) $invoice->discount) }}</td></tr>@endif
                @if($invoice->tax > 0)<tr><td>{{ __('Tax') }}</td><td style="text-align:end" class="mono">{{ \App\Services\BillingService::money((float) $invoice->tax) }}</td></tr>@endif
                <tr><td><strong>{{ __('Total') }}</strong></td><td style="text-align:end" class="mono"><strong>{{ $invDual['display'] }}</strong></td></tr>
            </tbody>
        </table>
        @unless($invDual['same'])<p class="mut" style="font-size:.85rem;margin:8px 0 0">{{ __('You pay exactly :amount', ['amount' => $invDual['exact']]) }}</p>@endunless
        <p><a href="{{ route('invoices.pdf', $invoice) }}" style="color:#9a6a00">↓ {{ __('Download PDF') }}</a></p>
    </div>

    @if($invoice->isPayable())
        @if($invoice->gateway === 'manual')
            <div class="card" style="margin-top:20px;border-color:var(--amb)" data-reveal>
                <div class="kicker">{{ __('Manual payment') }}</div>
                <p style="white-space:pre-line">{{ \Gateways\Manual\Gateway::instructions() }}</p>
                <dl class="spec">
                    <div><dt>{{ __('Send to') }}</dt><dd style="font-family:var(--sans)">{{ \Gateways\Manual\Gateway::accountDetails() }}</dd></div>
                    @if(\Gateways\Manual\Gateway::contact())
                        <div><dt>{{ __('Confirm via') }}</dt><dd style="font-family:var(--sans)">{{ \Gateways\Manual\Gateway::contact() }}</dd></div>
                    @endif
                </dl>
                <p class="mut" style="font-size:.85rem">{{ __('After you pay, our team approves the invoice and your service activates.') }}</p>
            </div>
        @endif
        <div class="card hot" style="margin-top:20px" data-reveal>
            <span class="flag">{{ __('Pay now') }}</span>
            <form method="POST" action="{{ route('invoices.pay', $invoice) }}">
                @csrf
                <label class="check"><input type="checkbox" name="use_wallet" value="1"> <span>{{ __('Use wallet balance') }} (<span class="mono">{{ \App\Services\BillingService::money((float) auth()->user()->balance) }}</span>)</span></label>
                <div class="field">
                    <label class="lbl">{{ __('Payment gateway') }}</label>
                    <select class="in" name="gateway">
                        @foreach($gateways as $gw)
                            <option value="{{ $gw['slug'] }}">{{ $gw['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn block lg" type="submit">{{ __('Pay :amount', ['amount' => \App\Services\BillingService::money((float) $invoice->total)]) }}</button>
            </form>
            @if(auth()->user()->stripe_pm_id)
                <form method="POST" action="{{ route('invoices.auto-renew', $invoice) }}" style="margin-top:10px">
                    @csrf
                    <button class="btn ghost block" type="submit">{{ __('Charge saved card') }}</button>
                </form>
            @endif
        </div>
    @endif

    @if($invoice->payments->count())
        <h2 style="margin-top:28px">{{ __('Payments') }}</h2>
        <div class="tblwrap" data-reveal>
            <table class="tbl">
                <thead><tr><th>{{ __('Gateway') }}</th><th>{{ __('Transaction') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Status') }}</th></tr></thead>
                <tbody>
                @foreach($invoice->payments as $payment)
                    <tr>
                        <td data-th="{{ __('Gateway') }}">{{ $payment->gateway }}</td>
                        <td data-th="{{ __('Transaction') }}" class="mono" style="font-size:.8rem">{{ $payment->txn_id }}</td>
                        <td data-th="{{ __('Amount') }}" class="mono">{{ $payment->amount }} {{ $payment->currency ?? $invoice->currency }}</td>
                        <td data-th="{{ __('Status') }}"><span class="pill">{{ $payment->status }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
