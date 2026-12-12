@extends('account')

@section('title', __('My Services'))

@section('acc')
<section class="section" style="padding-top:26px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('My Services') }}</div>
            <h1>{{ __('Your fleet, at a glance.') }}</h1>
            <p class="sub">{{ __('Green means playing. Amber means act now.') }}</p>
        </div>
        <div class="ph-actions">
            <a class="btn ghost" href="{{ route('shop.index') }}">@include('partials.icon', ['name' => 'plus']) {{ __('New service') }}</a>
        </div>
    </div>

    @if($services->count())
        <div class="card" style="padding:4px 20px" data-reveal>
            @foreach($services as $service)
                @php($daysLeft = $service->expires_at ? (int) now()->diffInDays($service->expires_at, false) : null)
                <div class="list-row">
                    <span class="li-thumb" aria-hidden="true" style="width:46px;height:46px;font-size:1.05rem">
                        @if($service->product->imageUrl())
                            <img src="{{ $service->product->imageUrl() }}" alt="">
                        @else
                            {{ mb_substr($service->product->name(), 0, 1) }}
                        @endif
                    </span>
                    <div class="lr-main">
                        <div class="lr-title">
                            <span class="led {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : 'off') }}"></span>
                            {{ $service->properties['server_name'] ?? $service->product->name() }}
                        </div>
                        <div class="lr-sub">
                            <span class="mono">#{{ $service->id }}</span> · {{ $service->product->name() }} · {{ \App\Services\BillingService::cycleLabel($service->cycle) }}
                            @if(! empty($service->properties['connection']))
                                · <span class="mono" style="color:var(--amb)">{{ $service->properties['connection'] }}</span>
                            @endif
                        </div>
                    </div>
                    <span class="pill {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : '') }}">{{ __($service->status) }}</span>
                    @if($service->isActive() && $daysLeft !== null)
                        <span class="pill {{ $daysLeft <= 3 ? 'bad' : ($daysLeft <= 14 ? 'warn' : '') }} hide-sm">
                            {{ $daysLeft < 0 ? __('Expired') : __(':days d left', ['days' => $daysLeft]) }}
                        </span>
                    @endif
                    <a class="btn dark sm" href="{{ route('services.show', $service) }}">{{ __('Manage') }}</a>
                </div>
            @endforeach
        </div>
        {{ $services->links() }}
    @else
        <div class="empty-state" data-reveal>
            <span class="es-ico">@include('partials.icon', ['name' => 'server'])</span>
            <h3>{{ __('No services yet.') }}</h3>
            <p>{{ __('Pick a plan and your server will be online in minutes.') }}</p>
            <div class="es-actions">
                <a class="btn" href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a>
                <a class="btn ghost" href="{{ route('tickets.create') }}">{{ __('Talk to support') }}</a>
            </div>
        </div>
    @endif
</section>
@endsection
