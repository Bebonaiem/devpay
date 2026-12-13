@extends('account')

@section('title', __('Dashboard'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Dashboard') }}</div>
            <h1>{{ __('Welcome back, :name.', ['name' => strtok($user->name, ' ')]) }}</h1>
            <p class="sub">{{ __('Everything that needs you, on one screen.') }}</p>
        </div>
        <div class="ph-actions">
            <a class="btn" href="{{ route('shop.index') }}">@include('partials.icon', ['name' => 'plus']) {{ __('Browse plans') }}</a>
            <a class="btn ghost" href="{{ route('services.index') }}">{{ __('My Services') }}</a>
        </div>
    </div>

    @if($dueTotal > 0)
        @php($dueDual = \App\Services\BillingService::dual((float) $dueTotal))
        <div class="card due-card" data-reveal>
            <span class="due-ico">@include('partials.icon', ['name' => 'alert'])</span>
            <div class="grow">
                <strong>{{ trans_choice('{1} :n invoice is open|[2,*] :n invoices are open', $due->count(), ['n' => $due->count()]) }}</strong>
                <div class="small mut">{{ __('Oldest due :date', ['date' => $due->first()->due_date?->format('Y-m-d') ?? '—']) }}</div>
            </div>
            <span class="due-amount mono">{{ $dueDual['display'] }}</span>
            <a class="btn" href="{{ route('invoices.show', $due->first()) }}">{{ __('Pay now') }}</a>
            <a class="btn ghost sm" href="{{ route('invoices.index') }}">{{ __('All invoices') }}</a>
        </div>
    @endif

    <div class="stat-grid" style="margin-top:18px">
        @php($displayCode = \App\Models\Currency::resolveDisplayCode())
        <a class="stat accent" href="{{ route('services.index') }}" style="color:inherit;text-decoration:none">
            <div class="s-label">{{ __('Services') }}</div>
            <div class="s-value">{{ $services->count() }}</div>
            <div class="s-sub">{{ __('active fleet') }}</div>
        </a>
        <a class="stat" href="{{ route('wallet.index') }}" style="color:inherit;text-decoration:none">
            <div class="s-label">{{ __('Wallet') }}</div>
            <div class="s-value">{{ \App\Services\BillingService::moneyIn((float) $user->walletBalanceIn($displayCode), $displayCode) }}</div>
            <div class="s-sub">{{ __('available') }}</div>
        </a>
        <a class="stat {{ $openTickets ? 'bad' : '' }}" href="{{ route('tickets.index') }}" style="color:inherit;text-decoration:none">
            <div class="s-label">{{ __('Support') }}</div>
            <div class="s-value">{{ $openTickets }}</div>
            <div class="s-sub">{{ __('open tickets') }}</div>
        </a>
        <div class="stat">
            <div class="s-label">{{ __('Referrals') }}</div>
            <div class="s-value">{{ $referralsCount ?? 0 }}</div>
            <div class="s-sub">{{ \App\Services\BillingService::money((float) ($referralsEarned ?? 0)) }} {{ __('earned') }}</div>
        </div>
    </div>

    <div class="dash">
        <div class="w big" data-reveal>
            <div class="card-head">
                <h2>{{ __('My Services') }}</h2>
                <a class="small" href="{{ route('services.index') }}">{{ __('View all') }}</a>
            </div>
            @forelse($services as $service)
                <div class="list-row" style="padding:13px 0">
                    <span class="led {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : 'off') }}"></span>
                    <div class="lr-main">
                        <div class="lr-title">{{ $service->properties['server_name'] ?? $service->product->name() }}</div>
                        <div class="lr-sub mono">#{{ $service->id }} · {{ \App\Services\BillingService::cycleLabel($service->cycle) }} · {{ __('Expires') }} {{ $service->expires_at?->format('Y-m-d') ?? '—' }}</div>
                    </div>
                    <span class="pill {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : '') }}">{{ __($service->status) }}</span>
                    <a class="btn dark sm" href="{{ route('services.show', $service) }}">{{ __('Manage') }}</a>
                </div>
            @empty
                <div class="empty-state" style="padding:32px 18px;margin-top:6px">
                    <span class="es-ico" style="width:52px;height:52px;border-radius:16px">@include('partials.icon', ['name' => 'server'])</span>
                    <h2>{{ __('No services yet.') }}</h2>
                    <p>{{ __('Pick a plan and your server will be online in minutes.') }}</p>
                    <div class="es-actions"><a class="btn sm" href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a></div>
                </div>
            @endforelse
        </div>

        <div class="w" data-reveal>
            <div class="card-head"><h2>{{ __('Expiring soon') }}</h2></div>
            @forelse($expiring as $service)
                <div class="list-row" style="padding:11px 0">
                    <span class="led warn"></span>
                    <div class="lr-main">
                        <div class="lr-title" style="font-size:.88rem">{{ $service->product->name() }}</div>
                        <div class="lr-sub">{{ $service->expires_at?->format('Y-m-d') }}</div>
                    </div>
                    <form method="POST" action="{{ route('services.renew', $service) }}">@csrf<button class="btn sm" type="submit">{{ __('Renew') }}</button></form>
                </div>
            @empty
                <p class="mut small" style="margin:0">{{ __('Nothing expires in the next 30 days.') }}</p>
            @endforelse

            <hr class="hr">
            <div class="card-head"><h2>{{ __('Referral link') }}</h2></div>
            <div class="frow">
                <input class="in mono" id="dash-ref-url" type="text" readonly value="{{ route('register', ['ref' => $user->referral_code]) }}" style="font-size:.76rem" aria-label="{{ __('Referral link') }}">
                <button class="btn dark sm" type="button" data-copy-target="#dash-ref-url" data-copied-text="{{ __('Copied!') }}" aria-label="{{ __('Copy') }}">@include('partials.icon', ['name' => 'copy']) <span data-copy-label>{{ __('Copy') }}</span></button>
            </div>
            <p class="faint tiny" style="margin:8px 0 0">{{ __('Share it — you earn on every first order.') }}</p>
        </div>

        <div class="w full" data-reveal>
            <div class="card-head">
                <h3>{{ __('Latest tickets') }}</h3>
                <a class="small" href="{{ route('tickets.index') }}">{{ __('All tickets') }}</a>
            </div>
            @forelse($tickets as $ticket)
                <div class="list-row" style="padding:12px 0">
                    <div class="lr-main">
                        <div class="lr-title" style="font-size:.92rem"><span class="mono faint">#{{ $ticket->id }}</span> {{ $ticket->subject }}</div>
                        <div class="lr-sub">{{ $ticket->updated_at->format('Y-m-d H:i') }}</div>
                    </div>
                    <span class="pill {{ $ticket->status === 'closed' ? '' : ($ticket->status === 'answered' ? 'ok' : 'warn') }}">{{ __($ticket->status) }}</span>
                    <a class="btn dark sm" href="{{ route('tickets.show', $ticket) }}">{{ __('View') }}</a>
                </div>
            @empty
                <p class="mut small" style="margin:0">{{ __('No tickets. Lucky you.') }}</p>
            @endforelse
        </div>
    </div>
</section>
@endsection
