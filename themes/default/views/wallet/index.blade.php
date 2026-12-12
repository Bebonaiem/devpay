@extends('account')

@section('title', __('Wallet'))

@section('acc')
@php($balanceDual = \App\Services\BillingService::dual((float) $user->balance))
@php($display = \App\Models\Currency::resolveDisplayCode())
@php($base = \App\Models\Currency::baseCode())
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Wallet') }}</div>
            <h1>{{ __('Money, ready to spend.') }}</h1>
            <p class="sub">{{ __('Top up once, check out in one click forever.') }}</p>
        </div>
        <div class="ph-actions">
            <a class="btn ghost" href="{{ route('wallet.cards') }}">@include('partials.icon', ['name' => 'card']) {{ __('Saved cards') }}</a>
        </div>
    </div>

    <div class="wallet-hero" data-reveal>
        <div class="wh-main">
            <span class="faint tiny" style="letter-spacing:.12em;text-transform:uppercase;font-weight:700">{{ __('Available balance') }}</span>
            <div class="wh-amount">{{ $balanceDual['display'] }}</div>
            @unless($balanceDual['same'])
                <div class="faint tiny mono">{{ $balanceDual['exact'] }}</div>
            @endunless
            <div class="wh-actions">
                <span class="status-line" style="margin:0"><span class="led ok"></span>{{ __('Ready to use at checkout') }}</span>
            </div>
        </div>
        <div class="wh-form">
            <div class="card flat" style="background:rgba(0,0,0,.22)">
                <div class="card-head"><h3>{{ __('Top up') }}</h3><span class="faint tiny">{{ $display }}</span></div>
                <form method="POST" action="{{ route('wallet.topup') }}" data-submit-loading>
                    @csrf
                    <div class="preset-row">
                        @foreach([10, 25, 50, 100] as $preset)
                            <button class="preset" type="button" data-topup="{{ $preset }}">{{ $preset }}</button>
                        @endforeach
                    </div>
                    <div class="frow" style="margin-top:10px">
                        <input class="in mono" id="topup-amount" type="number" name="amount" min="1" step="0.01" required placeholder="25.00" aria-label="{{ __('Amount in :code', ['code' => $display]) }}">
                        <button class="btn" type="submit">{{ __('Top up') }}</button>
                    </div>
                    <p class="faint tiny" style="margin:8px 0 0">
                        @if($display === $base)
                            {{ __('Charged in :code. The balance is ready the moment payment clears.', ['code' => $base]) }}
                        @else
                            {{ __('Type the amount in :code — it converts to :base on payment.', ['code' => $display, 'base' => $base]) }}
                        @endif
                    </p>
                </form>
            </div>
        </div>
    </div>

    <div class="grid-2" style="margin-top:22px">
        <div class="card" data-reveal>
            <div class="card-head">
                <h3>{{ __('Saved cards') }}</h3>
                @if($user->stripe_pm_id)
                    <span class="pill ok">{{ __('Active') }}</span>
                @else
                    <span class="pill">{{ __('Not set') }}</span>
                @endif
            </div>
            <p class="mut small">{{ __('Save a card once — renewal invoices are charged automatically when they are due.') }}</p>
            <a class="btn ghost block" href="{{ route('wallet.cards') }}">{{ __('Save / update card') }}</a>
        </div>

        <div class="card" data-reveal>
            <div class="card-head"><h3>{{ __('Referral link') }}</h3></div>
            <div class="frow">
                <input class="in mono" id="wal-ref-url" type="text" readonly value="{{ route('register', ['ref' => $user->referral_code]) }}" style="font-size:.76rem" aria-label="{{ __('Referral link') }}">
                <button class="btn dark sm" type="button" data-copy-target="#wal-ref-url" data-copied-text="{{ __('Copied!') }}">@include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy') }}</span></button>
            </div>
            <p class="faint tiny" style="margin:8px 0 0">{{ __(':count referrals · :earned earned', ['count' => $referralsCount ?? 0, 'earned' => \App\Services\BillingService::money((float) ($referralsEarned ?? 0))]) }}</p>
        </div>
    </div>

    <div class="card" style="margin-top:22px" data-reveal>
        <div class="card-head">
            <h3>{{ __('Transactions') }}</h3>
            <span class="faint tiny">{{ $transactions->total() }}</span>
        </div>
        @if($transactions->count())
            <div class="tblwrap" style="border:0;box-shadow:none;background:transparent">
                <table class="tbl">
                    <thead><tr><th>{{ __('Amount') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Date') }}</th></tr></thead>
                    <tbody>
                    @foreach($transactions as $tx)
                        <tr>
                            <td data-th="{{ __('Amount') }}" class="mono" style="color:{{ $tx->amount >= 0 ? 'var(--ok)' : 'var(--txt)' }};font-weight:600">
                                {{ (float) $tx->amount > 0 ? '+' : ((float) $tx->amount < 0 ? '−' : '') }}{{ \App\Services\BillingService::money(abs((float) $tx->amount)) }}
                            </td>
                            <td data-th="{{ __('Reason') }}"><span class="pill">{{ $tx->reason }}</span></td>
                            <td data-th="{{ __('Date') }}" class="mono faint">{{ $tx->created_at->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $transactions->links() }}
        @else
            <div class="empty-state" style="padding:32px 18px;border:0;background:transparent">
                <span class="es-ico" style="width:52px;height:52px;border-radius:16px">@include('partials.icon', ['name' => 'wallet'])</span>
                <h3>{{ __('Nothing here yet.') }}</h3>
                <p>{{ __('Top-ups, purchases and referral rewards will show up here.') }}</p>
            </div>
        @endif
    </div>
</section>

<script>
(function () {
    document.querySelectorAll('[data-topup]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById('topup-amount');
            if (input) { input.value = btn.dataset.topup; input.focus(); }
            document.querySelectorAll('[data-topup]').forEach(function (b) { b.classList.toggle('on', b === btn); });
        });
    });
})();
</script>
@endsection
