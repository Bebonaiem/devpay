{{--
    Floating payment picker. Trigger: any [data-open-pay] button
    (optionally data-open-pay="manual|stripe|..." to preselect).
    Params: $pmAction (pay form action), $pmTotal, $pmBalance,
    $pmGateways (enabled gateways), $pmInvoice (null on checkout).
    The manual-claim form (already-manual invoices) is a sibling form
    inside the panel so nothing nests inside the pay form.
--}}
@php($pmManualConfigured = \Gateways\Manual\Gateway::instructions() !== '' || \Gateways\Manual\Gateway::accountDetails() !== '')
@php($pmAlreadyManual = ($pmInvoice ?? null) && ($pmInvoice->gateway ?? null) === 'manual')
@php($pmSelectedKey = ($pmInvoice ?? null) && ($pmInvoice->gateway ?? null) ? ($pmInvoice->gateway.($pmInvoice->gateway_instance_id ? ':'.$pmInvoice->gateway_instance_id : '')) : null)
@php($pmManualKey = $pmAlreadyManual ? $pmSelectedKey : 'manual')
@php($pmCurrency = strtoupper((string) ($pmCurrency ?? (($pmInvoice ?? null) ? $pmInvoice->currency : \App\Models\Currency::resolveDisplayCode()))))
<div class="pm-modal" id="payModal" data-pm-total="{{ $pmTotal }}" data-pm-balance="{{ $pmBalance }}" data-pm-currency="{{ $pmCurrency }}" data-pm-exponent="{{ \App\Models\Currency::exponent($pmCurrency) }}" data-pm-manual-key="{{ $pmManualKey }}" data-pm-already-manual="{{ $pmAlreadyManual ? '1' : '0' }}" hidden>
    <div class="pm-backdrop" data-pm-close></div>
    <div class="pm-panel" role="dialog" aria-modal="true" aria-labelledby="pmTitle">
        <div class="pm-head">
            <h2 id="pmTitle">{{ __('Choose payment method') }}</h2>
            <button type="button" class="btn ghost sm icon" data-pm-close aria-label="{{ __('Close') }}">@include('partials.icon', ['name' => 'x'])</button>
        </div>

        <form id="pmPayForm" method="POST" action="{{ $pmAction }}" data-submit-loading>
            @csrf
            <div class="pm-methods" role="radiogroup" aria-label="{{ __('Payment method') }}">
                @forelse($pmGateways as $gw)
                    <label class="pay-opt">
                        <input type="radio" name="gateway" value="{{ $gw['key'] ?? $gw['slug'] }}" @checked($pmSelectedKey ? ($gw['key'] ?? $gw['slug']) === $pmSelectedKey : $loop->first)>
                        <span class="po-main">
                            <span class="po-name">{{ $gw['name'] }}</span>
                            <span class="po-sub">{{ $gw['slug'] === 'manual' ? __('Transfer off-site, then submit your claim for approval.') : __('You will be redirected to :gateway to complete payment.', ['gateway' => $gw['name']]) }}</span>
                        </span>
                        <span class="po-badge {{ $gw['slug'] === 'manual' ? 'manual' : '' }}">{{ $gw['slug'] === 'manual' ? __('Manual') : __('Instant') }}</span>
                    </label>
                @empty
                    <div class="notice warning" style="margin:0">
                        <span class="eico">@include('partials.icon', ['name' => 'alert'])</span>
                        <div>{{ __('No payment gateway is enabled right now. You can still pay from your wallet balance if it covers the total.') }}</div>
                    </div>
                @endforelse
            </div>

            <div class="wallet-box" style="margin-bottom:6px">
                <div class="wb-top">
                    <span class="eico">@include('partials.icon', ['name' => 'wallet'])</span>
                    <div>
                        <strong>{{ __('Wallet balance') }}</strong>
                        <div class="small mut">{{ $pmBalance >= $pmTotal ? __('Covers the full total') : __('Can be applied as partial credit') }}</div>
                    </div>
                    <span class="wb-balance">{{ \App\Services\BillingService::moneyIn((float) $pmBalance, $pmCurrency) }}</span>
                </div>
                <label class="switch" style="padding-bottom:0">
                    <input type="checkbox" name="use_wallet" value="1" @checked($pmBalance > 0)>
                    <span class="sw-text">
                        <strong>{{ __('Use wallet balance') }}</strong>
                        <small>{{ __('We credit it first, then charge the rest to the gateway.') }}</small>
                    </span>
                </label>
            </div>

            <div class="pm-due-row">
                <span>{{ __('Due by gateway') }}</span>
                <span class="mono" data-pm-due></span>
            </div>

            @foreach($pmGateways as $gw)
                @if($gw['slug'] === 'manual')
                    @php($manual = $gw['manual'] ?? ['instructions' => \Gateways\Manual\Gateway::instructions(), 'account' => \Gateways\Manual\Gateway::accountDetails(), 'contact' => \Gateways\Manual\Gateway::contact()])
                    <section class="pm-section" data-method-panel="{{ $gw['key'] ?? $gw['slug'] }}" hidden>
                        @if($manual['instructions'] !== '' || $manual['account'] !== '')
                            <p style="white-space:pre-line;margin-top:0">{{ $manual['instructions'] }}</p>
                            <dl class="spec" style="margin:0 0 12px">
                                <div><dt>{{ __('Send to') }}</dt><dd style="font-family:var(--sans)"><span id="pm-manual-account-{{ $loop->index }}" dir="ltr">{{ $manual['account'] }}</span></dd></div>
                                @if($manual['contact'] !== '')
                                    <div><dt>{{ __('Confirm via') }}</dt><dd style="font-family:var(--sans)">{{ $manual['contact'] }}</dd></div>
                                @endif
                                <div><dt>{{ __('Amount to send') }}</dt><dd class="mono" data-pm-due></dd></div>
                                <div><dt>{{ __('Reference') }}</dt><dd class="mono" id="pm-manual-reference-{{ $loop->index }}">{{ $pmInvoice ? $pmInvoice->displayNumber() : __('Invoice number') }}</dd></div>
                            </dl>
                            <div class="row-flex">
                                <button class="btn dark sm" type="button" data-copy-target="#pm-manual-account-{{ $loop->index }}" data-copied-text="{{ __('Copied!') }}">@include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy account') }}</span></button>
                                <button class="btn dark sm" type="button" data-copy-target="#pm-manual-reference-{{ $loop->index }}" data-copied-text="{{ __('Copied!') }}">@include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy reference') }}</span></button>
                            </div>
                            @if($pmAlreadyManual)
                                <p class="mut small" style="margin:12px 0 0">{{ __('After you pay, submit the claim form below so our team can approve your invoice right away.') }}</p>
                            @else
                                <p class="mut small" style="margin:12px 0 0">{{ __('After you place the order, your invoice number becomes your transfer reference.') }}</p>
                            @endif
                        @else
                            <div class="notice warning" style="margin:0">{{ __('Payment instructions are not configured yet. Please contact support.') }}</div>
                        @endif
                    </section>
                @else
                    <section class="pm-section" data-method-panel="{{ $gw['key'] ?? $gw['slug'] }}" hidden>
                        <p class="mut small" style="margin:0">{{ __('You will be redirected to :gateway to complete payment.', ['gateway' => $gw['name']]) }}</p>
                    </section>
                @endif
            @endforeach

            <button class="btn block lg" type="submit" data-pm-submit style="margin-top:16px">
                @include('partials.icon', ['name' => 'lock'])
                {{ __('Pay :amount', ['amount' => \App\Services\BillingService::moneyIn((float) $pmTotal, $pmCurrency)]) }}
            </button>
        </form>

        @if(($pmInvoice ?? null) && $pmAlreadyManual)
            <form method="POST" action="{{ route('invoices.manual-claim', $pmInvoice) }}" enctype="multipart/form-data" data-submit-loading data-method-panel="{{ $pmManualKey }}" hidden>
                @csrf
                <div class="pm-section" style="border-top:1px solid var(--line);margin-top:16px;padding-top:16px">
                    <div class="field">
                        <label class="lbl" for="pm-claim-reference">{{ __('Transfer reference (optional)') }}</label>
                        <input class="in" id="pm-claim-reference" type="text" name="reference" value="{{ old('reference', $pmInvoice->meta['manual_claim']['reference'] ?? '') }}" placeholder="{{ $pmInvoice->displayNumber() }}" maxlength="120">
                    </div>
                    <div class="field">
                        <label class="lbl" for="pm-claim-proof">{{ __('Proof of transfer (optional)') }}</label>
                        <input class="in" id="pm-claim-proof" type="file" name="proof" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <div class="help">{{ __('Screenshot or PDF, up to 5MB.') }}@if(! empty($pmInvoice->meta['manual_claim']['proof_name'])) {{ __('Current proof:') }} {{ $pmInvoice->meta['manual_claim']['proof_name'] }}@endif</div>
                    </div>
                    <button class="btn block" type="submit">@include('partials.icon', ['name' => 'check']) {{ __('I have paid — notify the team') }}</button>
                </div>
            </form>
        @endif

        @if(($pmInvoice ?? null) && (auth()->user()->defaultSavedPaymentMethod() || auth()->user()->stripe_pm_id))
            @php($pmDefaultCard = auth()->user()->defaultSavedPaymentMethod())
            <form method="POST" action="{{ route('invoices.auto-renew', $pmInvoice) }}" data-submit-loading style="margin-top:10px">
                @csrf
                <button class="btn ghost block" type="button" data-confirm-charge data-confirm-title="{{ __('Confirm charge') }}"
                    data-confirm-message="{{ $pmDefaultCard ? __('Charge :amount to :card?', ['amount' => \App\Services\BillingService::moneyIn((float) $pmTotal, $pmCurrency), 'card' => $pmDefaultCard->brandLabel()]) : __('Charge :amount to your saved card?', ['amount' => \App\Services\BillingService::moneyIn((float) $pmTotal, $pmCurrency)]) }}"
                    data-confirm-action="{{ __('Charge now') }}">{{ __('Charge saved card') }}</button>
            </form>
        @endif
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('payModal');
    if (!modal || modal.dataset.pmInit) return;
    modal.dataset.pmInit = '1';
    var lastTrigger = null;

    function sync() {
        var sel = modal.querySelector('input[name="gateway"]:checked');
        var slug = sel ? sel.value : '';
        modal.querySelectorAll('[data-method-panel]').forEach(function (p) {
            p.hidden = p.dataset.methodPanel !== slug;
        });
        var wallet = modal.querySelector('input[name="use_wallet"]');
        var total = parseFloat(modal.dataset.pmTotal || '0');
        var balance = parseFloat(modal.dataset.pmBalance || '0');
        var due = total - (wallet && wallet.checked ? Math.min(balance, total) : 0);
        var exp = parseInt(modal.dataset.pmExponent || '2', 10);
        var text = due.toFixed(isNaN(exp) ? 2 : exp) + ' ' + modal.dataset.pmCurrency;
        modal.querySelectorAll('[data-pm-due]').forEach(function (el) { el.textContent = text; });
        var submit = modal.querySelector('[data-pm-submit]');
        if (submit) {
            var manualKey = modal.dataset.pmManualKey || 'manual';
            submit.hidden = (slug === manualKey || slug.indexOf('manual:') === 0) && modal.dataset.pmAlreadyManual === '1';
        }
    }

    function open(trigger, preset) {
        lastTrigger = trigger;
        if (preset) {
            var r = modal.querySelector('input[name="gateway"][value="' + preset + '"]');
            if (r) r.checked = true;
        }
        sync();
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
        var closeBtn = modal.querySelector('[data-pm-close]');
        if (closeBtn) closeBtn.focus();
    }

    function close() {
        modal.hidden = true;
        document.body.style.overflow = '';
        if (lastTrigger) lastTrigger.focus();
    }

    document.querySelectorAll('[data-open-pay]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            open(btn, btn.dataset.openPay || null);
        });
    });
    modal.querySelectorAll('[data-pm-close]').forEach(function (el) {
        el.addEventListener('click', close);
    });
    modal.addEventListener('change', sync);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) close();
    });
    sync();
})();
</script>
