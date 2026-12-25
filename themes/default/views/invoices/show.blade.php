@extends('account')

@section('title', __('Invoice').' '.$invoice->displayNumber())

@section('acc')
<section class="section" style="padding-top:22px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('invoices.index') }}">{{ __('Invoices') }}</a>
        <span class="sep">/</span>
        <span class="cur mono">{{ $invoice->displayNumber() }}</span>
    </nav>

    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Invoice') }}</div>
            <h1 style="font-family:var(--mono);letter-spacing:-0.02em">{{ $invoice->displayNumber() }}</h1>
            <p class="sub">{{ __('Issued') }} {{ $invoice->created_at->format('Y-m-d') }} · {{ __('Due') }} {{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</p>
        </div>
        <div class="ph-actions">
            <a class="btn ghost" href="{{ route('invoices.pdf', $invoice) }}">@include('partials.icon', ['name' => 'download']) {{ __('Download PDF') }}</a>
            @if($invoice->isPayable())
                <button class="btn" type="button" data-open-pay>@include('partials.icon', ['name' => 'card']) {{ __('Pay :amount', ['amount' => \App\Services\BillingService::moneyIn((float) $invoice->total, (string) $invoice->currency)]) }}</button>
            @endif
        </div>
    </div>

    {{-- Manual transfer details and the claim form live inside the payment modal. --}}

    <div class="invoice-layout">
        <div class="doc" data-reveal>
            <div class="doc-head">
                <div class="doc-brand">
                    <span class="brand-mark" aria-hidden="true"><svg width="19" height="19" viewBox="0 0 32 32"><rect x="4" y="4" width="24" height="24" rx="6" fill="#ffb224"/><path d="M9 12h14M9 16h14M9 20h8" stroke="#241503" stroke-width="2.6" stroke-linecap="round"/></svg></span>
                    <div>
                        <strong>{{ \App\Models\Setting::get('site.company_name', config('app.name')) }}</strong>
                        <div class="faint tiny">{{ \App\Models\Setting::get('site.company_address', '') }}</div>
                    </div>
                </div>
                <div class="doc-meta">
                    <span class="stamp {{ $invoice->status }}">{{ __($invoice->status) }}</span>
                    <div class="mono">{{ $invoice->displayNumber() }}</div>
                    <div class="faint tiny">{{ $invoice->created_at->format('Y-m-d') }}</div>
                </div>
            </div>

            <div class="doc-parties">
                <div>
                    <span class="k">{{ __('Billed to') }}</span>
                    <strong>{{ $invoice->snapshot()['user']['name'] ?? $invoice->user->name }}</strong>
                    <div class="faint tiny">{{ $invoice->snapshot()['user']['email'] ?? $invoice->user->email }}</div>
                    @if($invoice->snapshot()['user']['country'] ?? $invoice->user->country)
                        <div class="faint tiny">{{ $invoice->snapshot()['user']['country'] ?? $invoice->user->country }}</div>
                    @endif
                </div>
                <div>
                    <span class="k">{{ __('Details') }}</span>
                    @if($invoice->order_id)
                        <div class="small">{{ __('From order') }} <span class="mono">#{{ $invoice->order_id }}</span></div>
                    @endif
                    <div class="small">{{ __('Due') }} <span class="mono">{{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</span></div>
                    @if($invoice->paid_at)
                        <div class="small">{{ __('Paid') }} <span class="mono">{{ $invoice->paid_at->format('Y-m-d') }}</span></div>
                    @endif
                </div>
            </div>

            @php($invDual = \App\Services\BillingService::dualIn((float) $invoice->total, (string) $invoice->currency))
            @php($lineLabel = $invoice->type === 'wallet' ? __('Wallet top-up') : ($invoice->service?->product?->name() ?? (__('Order').($invoice->order_id ? ' #'.$invoice->order_id : ''))))
            <div class="doc-lines">
                <div class="dl-row dl-head"><span>{{ __('Description') }}</span><span>{{ __('Amount') }}</span></div>
                <div class="dl-row"><span>{{ $lineLabel }}</span><span class="mono">{{ \App\Services\BillingService::moneyIn((float) $invoice->subtotal, (string) $invoice->currency) }}</span></div>
                @if($invoice->setup_fee > 0)
                    <div class="dl-row"><span>{{ __('Setup fee') }}</span><span class="mono">{{ \App\Services\BillingService::moneyIn((float) $invoice->setup_fee, (string) $invoice->currency) }}</span></div>
                @endif
                @if($invoice->discount > 0)
                    <div class="dl-row"><span>{{ __('Discount') }}@if($invoice->coupon) <span class="faint tiny mono">{{ $invoice->coupon->code }}</span>@endif</span><span class="mono" style="color:var(--ok)">−{{ \App\Services\BillingService::moneyIn((float) $invoice->discount, (string) $invoice->currency) }}</span></div>
                @endif
                @if($invoice->tax > 0)
                    <div class="dl-row"><span>{{ __('Tax') }}</span><span class="mono">{{ \App\Services\BillingService::moneyIn((float) $invoice->tax, (string) $invoice->currency) }}</span></div>
                @endif
                @if(! empty($invoice->meta['wallet_paid']))
                    <div class="dl-row"><span>{{ __('Wallet credit') }}</span><span class="mono" style="color:var(--ok)">−{{ \App\Services\BillingService::moneyIn((float) $invoice->meta['wallet_paid'], (string) $invoice->currency) }}</span></div>
                @endif
                <div class="dl-row dl-total"><span>{{ __('Total') }}</span><span class="mono">{{ $invDual['display'] }}</span></div>
                @unless($invDual['same'])
                    <div class="dl-note">{{ __('Equivalent in :code: :amount', ['code' => \App\Models\Currency::resolveDisplayCode(), 'amount' => $invDual['exact']]) }}</div>
                @endunless
            </div>

            <div class="doc-foot">
                <span class="faint tiny">{{ __('Thank you for your business.') }}</span>
                <span class="faint tiny mono">{{ strtoupper(app()->getLocale()) }} · {{ $invoice->currency }}</span>
            </div>
        </div>

        <aside class="stack">
            @if($invoice->isPayable())
                <div class="card hot" id="pay" data-reveal>
                    <div class="card-head"><h2>{{ __('Pay now') }}</h2><span class="pill warn">{{ __($invoice->status) }}</span></div>
                    <p class="mut small">{{ __('Pick a payment method to continue securely.') }}</p>
                    <button class="btn block lg" type="button" data-open-pay>@include('partials.icon', ['name' => 'card']) {{ __('Choose payment method') }}</button>
                    <p class="faint tiny" style="margin:10px 0 0;text-align:center">{{ __('Wallet balance') }}: <span class="mono">{{ \App\Services\BillingService::moneyIn((float) ($walletBalance ?? 0), (string) $invoice->currency) }}</span></p>
                    @if(auth()->user()->defaultSavedPaymentMethod() || auth()->user()->stripe_pm_id)
                        @php($defaultCard = auth()->user()->defaultSavedPaymentMethod())
                        <form method="POST" action="{{ route('invoices.auto-renew', $invoice) }}" style="margin-top:8px">@csrf
                            <button class="btn ghost block" type="button" data-confirm-charge data-confirm-title="{{ __('Confirm charge') }}"
                                data-confirm-message="{{ $defaultCard ? __('Charge :amount to :card?', ['amount' => \App\Services\BillingService::moneyIn((float) $invoice->total, (string) $invoice->currency), 'card' => $defaultCard->brandLabel()]) : __('Charge :amount to your saved card?', ['amount' => \App\Services\BillingService::moneyIn((float) $invoice->total, (string) $invoice->currency)]) }}"
                                data-confirm-action="{{ __('Charge now') }}">{{ __('Charge saved card') }}</button>
                        </form>
                    @endif
                    <p class="faint tiny" style="margin:10px 0 0;text-align:center">{{ __('Secure payment. We never store card details.') }}</p>
                </div>
            @else
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Receipt') }}</h2><span class="pill {{ $invoice->status === 'paid' ? 'ok' : '' }}">{{ __($invoice->status) }}</span></div>
                    <dl class="kvlist">
                    <div class="kv"><dt>{{ __('Total') }}</dt><dd>{{ \App\Services\BillingService::moneyIn((float) $invoice->total, (string) $invoice->currency) }}</dd></div>
                    <div class="kv"><dt>{{ __('Paid at') }}</dt><dd>{{ $invoice->paid_at?->format('Y-m-d H:i') ?? '—' }}</dd></div>
                    <div class="kv"><dt>{{ __('Gateway') }}</dt><dd>{{ $invoice->gateway ?? '—' }}</dd></div>
                    </dl>
                    <a class="btn ghost block mt-16" href="{{ route('invoices.pdf', $invoice) }}">@include('partials.icon', ['name' => 'download']) {{ __('Download PDF') }}</a>
                </div>
            @endif

            @if($invoice->payments->count())
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Payments') }}</h2></div>
                    @foreach($invoice->payments as $payment)
                        <div class="list-row" style="padding:11px 0">
                            <div class="lr-main">
                                <div class="lr-title" style="font-size:.88rem">{{ ucfirst($payment->gateway) }}</div>
                                <div class="lr-sub mono">{{ \Illuminate\Support\Str::limit((string) $payment->txn_id, 26) }}</div>
                            </div>
                            <span class="mono small">{{ $payment->amount }} {{ $payment->currency ?? $invoice->currency }}</span>
                            <span class="pill {{ $payment->status === 'succeeded' ? 'ok' : ($payment->status === 'failed' ? 'bad' : '') }}">{{ __($payment->status) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </aside>
    </div>
</section>

    @if($invoice->isPayable())
        @include('partials.payment-modal', [
            'pmAction' => route('invoices.pay', $invoice),
            'pmTotal' => (float) $invoice->total,
            'pmBalance' => (float) ($walletBalance ?? 0),
            'pmCurrency' => (string) $invoice->currency,
            'pmGateways' => $gateways,
            'pmInvoice' => $invoice,
        ])
    @endif
@endsection
