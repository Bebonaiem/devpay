@extends('account')

@section('title', __('Wallet'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Wallet') }}</div>
    @php($balanceDual = \App\Services\BillingService::dual((float) $user->balance))
    <h1><span class="mono">{{ $balanceDual['display'] }}</span> @unless($balanceDual['same'])<small style="font-size:1rem" class="mut">{{ $balanceDual['exact'] }}</small>@endunless</h1>
    <p class="mut">{{ __('Top up once, check out in one click forever.') }}</p>

    <div class="dash">
        <div class="w big" data-reveal>
            <div class="kicker">{{ __('Top up') }}</div>
            @php($base = \App\Models\Currency::baseCode())
            @php($display = \App\Models\Currency::resolveDisplayCode())
            <form method="POST" action="{{ route('wallet.topup') }}" class="frow">
                @csrf
                <input class="in mono" type="number" name="amount" min="1" step="0.01" required placeholder="25.00" aria-label="{{ __('Amount in :code', ['code' => $display]) }}">
                <button class="btn" type="submit" style="white-space:nowrap">{{ __('Top up with Stripe') }}</button>
            </form>
            <p class="mut" style="font-size:.82rem;margin:8px 0 0">{{ __('Type the amount in :code — it converts to :base on payment.', ['code' => $display, 'base' => $base]) }}</p>
            <hr class="hr">
            <div class="kicker">{{ __('Referral link') }}</div>
            <p><code class="addr" style="word-break:break-all;font-size:.8rem">{{ route('register', ['ref' => $user->referral_code]) }}</code></p>
            <p class="mut" style="font-size:.85rem">{{ __('Earn credit for every friend who orders.') }}</p>
        </div>
        <div class="w" data-reveal>
            <div class="kicker">{{ __('Saved cards') }}</div>
            <p class="mut" style="font-size:.88rem">{{ __('One-click renewals.') }}</p>
            <a class="btn ghost sm block" href="{{ route('wallet.cards') }}">{{ __('Save / update card') }}</a>
        </div>
        <div class="w full" data-reveal>
            <div class="kicker">{{ __('Transactions') }}</div>
            <table class="tbl">
                <thead><tr><th>{{ __('Amount') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Date') }}</th></tr></thead>
                <tbody>
                @forelse($transactions as $tx)
                    <tr>
                        <td data-th="{{ __('Amount') }}" class="mono" style="font-size:1.02rem;color:{{ $tx->amount >= 0 ? 'var(--ok)' : 'var(--txt)' }}">{{ (float) $tx->amount > 0 ? '+' : ((float) $tx->amount < 0 ? '−' : '') }}{{ \App\Services\BillingService::money(abs((float) $tx->amount)) }}</td>
                        <td data-th="{{ __('Reason') }}"><span class="pill">{{ $tx->reason }}</span></td>
                        <td data-th="{{ __('Date') }}" class="mono">{{ $tx->created_at->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" style="text-align:center;padding:30px;color:var(--dim)">{{ __('Nothing here yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            {{ $transactions->links() }}
        </div>
    </div>
</section>
@endsection
