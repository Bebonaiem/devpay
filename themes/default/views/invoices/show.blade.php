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
                <a class="btn" href="#pay">@include('partials.icon', ['name' => 'card']) {{ __('Pay :amount', ['amount' => \App\Services\BillingService::money((float) $invoice->total)]) }}</a>
            @endif
        </div>
    </div>

    @if($invoice->isPayable() && $invoice->gateway === 'manual')
        <div class="grid-2" style="margin-bottom:22px">
            <div class="card" style="border-color:rgba(255,178,36,.3)" data-reveal>
                <div class="card-head"><h2>{{ __('Manual payment') }}</h2></div>
                @if(\Gateways\Manual\Gateway::instructions() !== '' || \Gateways\Manual\Gateway::accountDetails() !== '')
                    <p style="white-space:pre-line">{{ \Gateways\Manual\Gateway::instructions() }}</p>
                    <dl class="spec">
                        <div><dt>{{ __('Send to') }}</dt><dd style="font-family:var(--sans)"><span id="manual-account" dir="ltr">{{ \Gateways\Manual\Gateway::accountDetails() }}</span></dd></div>
                        @if(\Gateways\Manual\Gateway::contact())
                            <div><dt>{{ __('Confirm via') }}</dt><dd style="font-family:var(--sans)">{{ \Gateways\Manual\Gateway::contact() }}</dd></div>
                        @endif
                        <div><dt>{{ __('Amount to send') }}</dt><dd class="mono" id="manual-amount">{{ \App\Services\BillingService::money((float) $invoice->total) }}</dd></div>
                        <div><dt>{{ __('Reference') }}</dt><dd class="mono" id="manual-reference">{{ $invoice->displayNumber() }}</dd></div>
                    </dl>
                    <div class="row-flex" style="margin-bottom:14px">
                        <button class="btn dark sm" type="button" data-copy-target="#manual-account" data-copied-text="{{ __('Copied!') }}">@include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy account') }}</span></button>
                        <button class="btn dark sm" type="button" data-copy-target="#manual-amount" data-copied-text="{{ __('Copied!') }}">@include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy amount') }}</span></button>
                        <button class="btn dark sm" type="button" data-copy-target="#manual-reference" data-copied-text="{{ __('Copied!') }}">@include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy reference') }}</span></button>
                    </div>
                    <p class="mut small" style="margin:0">{{ __('Use the invoice number as your transfer reference, then submit the claim below so our team can approve your invoice right away.') }}</p>
                @else
                    <div class="notice warning" style="margin:0">{{ __('Payment instructions are not configured yet. Please contact support.') }}</div>
                @endif
            </div>
            <div class="card flat" data-reveal>
                <div class="card-head"><h2>{{ __('Status') }}</h2></div>
                <dl class="kvlist">
                <div class="kv"><dt>{{ __('Invoice') }}</dt><dd>{{ $invoice->displayNumber() }}</dd></div>
                <div class="kv"><dt>{{ __('Amount due') }}</dt><dd style="color:var(--amb)">{{ \App\Services\BillingService::money((float) $invoice->total) }}</dd></div>
                <div class="kv"><dt>{{ __('Current status') }}</dt><dd><span class="pill warn">{{ __($invoice->status) }}</span></dd></div>
                </dl>
            </div>
        </div>

        <div class="card" style="margin-bottom:22px" data-reveal>
            <div class="card-head"><h2>{{ __('Already paid?') }}</h2></div>
            @if(! empty($invoice->meta['manual_claim']['claimed_at'] ?? null))
                <div class="notice success" role="status">
                    <span class="eico">@include('partials.icon', ['name' => 'check-circle'])</span>
                    <div>{{ __('Claim submitted on :date', ['date' => \Illuminate\Support\Carbon::parse($invoice->meta['manual_claim']['claimed_at'])->format('Y-m-d H:i')]) }}@if(! empty($invoice->meta['manual_claim']['reference'])) · {{ $invoice->meta['manual_claim']['reference'] }}@endif</div>
                </div>
                <p class="mut small">{{ __('After you pay, our team approves the invoice and your service activates.') }}</p>
            @endif
            <form method="POST" action="{{ route('invoices.manual-claim', $invoice) }}" enctype="multipart/form-data" data-submit-loading>
                @csrf
                <div class="grid-2">
                    <div class="field">
                        <label class="lbl" for="manual-claim-reference">{{ __('Transfer reference (optional)') }}</label>
                        <input class="in" id="manual-claim-reference" type="text" name="reference" value="{{ old('reference', $invoice->meta['manual_claim']['reference'] ?? '') }}" placeholder="{{ $invoice->displayNumber() }}" maxlength="120">
                    </div>
                    <div class="field">
                        <label class="lbl" for="manual-claim-proof">{{ __('Proof of transfer (optional)') }}</label>
                        <input class="in" id="manual-claim-proof" type="file" name="proof" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <div class="help">{{ __('Screenshot or PDF, up to 5MB.') }}@if(! empty($invoice->meta['manual_claim']['proof_name'])) {{ __('Current proof:') }} {{ $invoice->meta['manual_claim']['proof_name'] }}@endif</div>
                    </div>
                </div>
                <button class="btn" type="submit">@include('partials.icon', ['name' => 'check']) {{ __('I have paid — notify the team') }}</button>
            </form>
        </div>
    @endif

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

            @php($invDual = \App\Services\BillingService::dual((float) $invoice->total))
            @php($lineLabel = $invoice->type === 'wallet' ? __('Wallet top-up') : ($invoice->service?->product?->name() ?? (__('Order').($invoice->order_id ? ' #'.$invoice->order_id : ''))))
            <div class="doc-lines">
                <div class="dl-row dl-head"><span>{{ __('Description') }}</span><span>{{ __('Amount') }}</span></div>
                <div class="dl-row"><span>{{ $lineLabel }}</span><span class="mono">{{ \App\Services\BillingService::money((float) $invoice->subtotal) }}</span></div>
                @if($invoice->setup_fee > 0)
                    <div class="dl-row"><span>{{ __('Setup fee') }}</span><span class="mono">{{ \App\Services\BillingService::money((float) $invoice->setup_fee) }}</span></div>
                @endif
                @if($invoice->discount > 0)
                    <div class="dl-row"><span>{{ __('Discount') }}@if($invoice->coupon) <span class="faint tiny mono">{{ $invoice->coupon->code }}</span>@endif</span><span class="mono" style="color:var(--ok)">−{{ \App\Services\BillingService::money((float) $invoice->discount) }}</span></div>
                @endif
                @if($invoice->tax > 0)
                    <div class="dl-row"><span>{{ __('Tax') }}</span><span class="mono">{{ \App\Services\BillingService::money((float) $invoice->tax) }}</span></div>
                @endif
                @if(! empty($invoice->meta['wallet_paid']))
                    <div class="dl-row"><span>{{ __('Wallet credit') }}</span><span class="mono" style="color:var(--ok)">−{{ \App\Services\BillingService::money((float) $invoice->meta['wallet_paid']) }}</span></div>
                @endif
                <div class="dl-row dl-total"><span>{{ __('Total') }}</span><span class="mono">{{ $invDual['display'] }}</span></div>
                @unless($invDual['same'])
                    <div class="dl-note">{{ __('You pay exactly :amount', ['amount' => $invDual['exact']]) }}</div>
                @endunless
            </div>

            <div class="doc-foot">
                <span class="faint tiny">{{ __('Thank you for your business.') }}</span>
                <span class="faint tiny mono">{{ strtoupper(app()->getLocale()) }} · {{ \App\Models\Currency::resolveDisplayCode() }}</span>
            </div>
        </div>

        <aside class="stack">
            @if($invoice->isPayable())
                <div class="card hot" id="pay" data-reveal>
                    <div class="card-head"><h2>{{ __('Pay now') }}</h2><span class="pill warn">{{ __($invoice->status) }}</span></div>
                    <form method="POST" action="{{ route('invoices.pay', $invoice) }}" data-submit-loading>
                        @csrf
                        <div class="wallet-box" style="margin-bottom:12px">
                            <label class="switch" style="padding:0">
                                <input type="checkbox" name="use_wallet" value="1" @checked((float) auth()->user()->balance > 0)>
                                <span class="sw-text">
                                    <strong>{{ __('Use wallet balance') }}</strong>
                                    <small>{{ \App\Services\BillingService::money((float) auth()->user()->balance) }} {{ __('available') }}</small>
                                </span>
                            </label>
                        </div>
                        @if($gateways->count())
                            <label class="lbl">{{ __('Payment gateway') }}</label>
                            @foreach($gateways as $gw)
                                <label class="pay-opt" style="margin-bottom:8px">
                                    <input type="radio" name="gateway" value="{{ $gw['slug'] }}" @checked($loop->first)>
                                    <span class="po-main"><span class="po-name">{{ $gw['name'] }}</span></span>
                                </label>
                            @endforeach
                        @endif
                        <button class="btn block lg" type="submit">{{ __('Pay :amount', ['amount' => \App\Services\BillingService::money((float) $invoice->total)]) }}</button>
                    </form>
                    @if(auth()->user()->defaultSavedPaymentMethod() || auth()->user()->stripe_pm_id)
                        <form method="POST" action="{{ route('invoices.auto-renew', $invoice) }}" style="margin-top:8px">@csrf
                            <button class="btn ghost block" type="submit">{{ __('Charge saved card') }}</button>
                        </form>
                    @endif
                    <p class="faint tiny" style="margin:10px 0 0;text-align:center">{{ __('Secure payment. We never store card details.') }}</p>
                </div>
            @else
                <div class="card" data-reveal>
                    <div class="card-head"><h2>{{ __('Receipt') }}</h2><span class="pill {{ $invoice->status === 'paid' ? 'ok' : '' }}">{{ __($invoice->status) }}</span></div>
                    <dl class="kvlist">
                    <div class="kv"><dt>{{ __('Total') }}</dt><dd>{{ \App\Services\BillingService::money((float) $invoice->total) }}</dd></div>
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
@endsection
