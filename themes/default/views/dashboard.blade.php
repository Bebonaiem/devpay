@extends('account')

@section('title', __('Dashboard'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Dashboard') }}</div>
    <h1>{{ __('Welcome back, :name.', ['name' => strtok($user->name, ' ')]) }}</h1>
    <p class="mut">{{ __('Everything that needs you, on one screen.') }}</p>

    @if($dueTotal > 0)
        @php($dueDual = \App\Services\BillingService::dual((float) $dueTotal))
        <div class="dash">
            <div class="w full action-needed" data-reveal>
                <div class="kicker">{{ __('Amount due') }}</div>
                <div class="amt">{{ $dueDual['display'] }} @unless($dueDual['same'])<small style="font-size:1rem" class="mut">{{ __('Charged exactly :amount', ['amount' => $dueDual['exact']]) }}</small>@endunless</div>
                <p class="mut" style="font-size:.9rem">
                    {{ trans_choice('{1} :n invoice open|[2,*] :n invoices open', $due->count(), ['n' => $due->count()]) }}
                    — {{ __('oldest due :date', ['date' => $due->first()->due_date?->format('Y-m-d') ?? '—']) }}
                </p>
                <a class="btn" href="{{ route('invoices.show', $due->first()) }}">{{ __('Pay now') }}</a>
                <a class="btn ghost" href="{{ route('invoices.index') }}">{{ __('All invoices') }}</a>
            </div>
        </div>
    @endif

    <div class="dash">
        <div class="w">
            <div class="kicker">{{ __('Services') }}</div>
            <div class="amt">{{ $services->count() }}</div>
            <p class="mut" style="font-size:.85rem">{{ __('active fleet') }}</p>
            <a class="btn ghost sm block" href="{{ route('services.index') }}">{{ __('My Services') }}</a>
        </div>
        <div class="w">
            <div class="kicker">{{ __('Wallet') }}</div>
            @php($walletDual = \App\Services\BillingService::dual((float) $user->balance))
            <div class="amt">{{ $walletDual['display'] }}</div>
            <p class="mut" style="font-size:.85rem">{{ \App\Models\Currency::resolveDisplayCode() }} {{ __('available') }}@unless($walletDual['same']) · {{ $walletDual['exact'] }}@endunless</p>
            <a class="btn ghost sm block" href="{{ route('wallet.index') }}">{{ __('Top up') }}</a>
        </div>
        <div class="w">
            <div class="kicker">{{ __('Support') }} @if($openTickets)<span class="pill warn">{{ $openTickets }}</span>@endif</div>
            <div class="amt">{{ $openTickets }}</div>
            <p class="mut" style="font-size:.85rem">{{ __('open tickets') }}</p>
            <a class="btn ghost sm block" href="{{ route('tickets.create') }}">{{ __('Get help') }}</a>
        </div>

        <div class="w big" data-reveal>
            <div class="kicker">{{ __('My Services') }}</div>
            @forelse($services as $service)
                <div class="svc">
                    <span class="led {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : 'off') }}"></span>
                    <div class="grow">
                        <div class="nm">{{ $service->product->name() }}</div>
                        <div class="sub">#{{ $service->id }} · {{ \App\Services\BillingService::cycleLabel($service->cycle) }} · {{ __('Expires') }} {{ $service->expires_at?->format('Y-m-d') ?? '—' }}</div>
                    </div>
                    <span class="pill {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : '') }}">{{ $service->status }}</span>
                    <a class="btn dark sm" href="{{ route('services.show', $service) }}">{{ __('Manage') }}</a>
                </div>
            @empty
                <p class="mut">{{ __('No services yet.') }} <a href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a></p>
            @endforelse
        </div>

        <div class="w" data-reveal>
            <div class="kicker">{{ __('Referral link') }}</div>
            <p><code class="addr" style="word-break:break-all;font-size:.78rem">{{ route('register', ['ref' => $user->referral_code]) }}</code></p>
            <p class="mut" style="font-size:.82rem">{{ __('Earn credit for every friend who orders.') }}</p>
            @if($expiring->count())
                <hr class="hr">
                <div class="kicker">{{ __('Expiring soon') }}</div>
                @foreach($expiring as $service)
                    <div class="svc">
                        <span class="led warn"></span>
                        <div class="grow">
                            <div class="nm" style="font-size:.88rem">{{ $service->product->name() }}</div>
                            <div class="sub">{{ $service->expires_at?->format('Y-m-d') }}</div>
                        </div>
                        <form method="POST" action="{{ route('services.renew', $service) }}">@csrf<button class="btn sm" type="submit">{{ __('Renew') }}</button></form>
                    </div>
                @endforeach
            @endif
        </div>

        <div class="w full" data-reveal>
            <div class="kicker">{{ __('Latest tickets') }}</div>
            @forelse($tickets as $ticket)
                <div class="svc">
                    <div class="grow">
                        <div class="nm" style="font-size:.92rem"><span class="mono">#{{ $ticket->id }}</span> {{ $ticket->subject }}</div>
                        <div class="sub">{{ $ticket->updated_at->format('Y-m-d H:i') }}</div>
                    </div>
                    <span class="pill">{{ $ticket->status }}</span>
                    <a class="btn dark sm" href="{{ route('tickets.show', $ticket) }}">{{ __('View') }}</a>
                </div>
            @empty
                <p class="mut" style="font-size:.9rem">{{ __('No tickets. Lucky you.') }}</p>
            @endforelse
        </div>
    </div>
</section>
@endsection
