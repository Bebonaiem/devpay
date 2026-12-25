@extends('account')

@section('title', __('Upgrade plan'))

@section('acc')
<section class="section" style="padding-top:24px">
    <nav class="crumbs" aria-label="Breadcrumb">
        <a href="{{ route('services.index') }}">{{ __('My Services') }}</a>
        <span class="sep">/</span>
        <a href="{{ route('services.show', $service) }}">{{ $service->properties['server_name'] ?? $service->product->name() }}</a>
        <span class="sep">/</span>
        <span class="cur">{{ __('Upgrade plan') }}</span>
    </nav>

    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Upgrade plan') }}</div>
            <h1>{{ $service->product->name() }} → {{ __('something bigger') }}</h1>
            <p class="sub">{{ __('You only pay the prorated difference for the remaining days. No reinstall, no downtime.') }}</p>
        </div>
    </div>

    @php($oldPrice = (float) ($service->product->priceFor($service->cycle)?->price ?? 0))
    @php($daysTotal = \App\Services\BillingService::cycleDays($service->cycle))
    @php($daysLeft = max(0, (int) now()->diffInDays($service->expires_at, false)))
    @php($ratio = $daysTotal > 0 ? min(1, $daysLeft / $daysTotal) : 1)

    @if($plans->count())
        <div class="grid">
            @foreach($plans as $plan)
                @php($cyclePrice = $plan->priceFor($service->cycle)?->price)
                @php($newPrice = (float) ($cyclePrice ?? 0))
                @php($diff = max(0, round(($newPrice - $oldPrice) * $ratio, 2)))
                @php($svcCode = strtoupper((string) ($service->currency ?: \App\Models\Currency::baseCode())))
                @php($diffInService = round($diff * (\App\Models\Currency::rateFor($svcCode) ?? 1), \App\Models\Currency::exponent($svcCode)))
                <div class="card plan-card {{ $newPrice > $oldPrice ? 'lift' : '' }}" data-reveal>
                    <div class="kicker">{{ \App\Services\BillingService::cycleLabel($service->cycle) }}</div>
                    <h2 style="font-size:1.2rem;margin:0">{{ $plan->name() }}</h2>
                    <p class="mut small" style="margin:6px 0 0">{{ \Illuminate\Support\Str::limit($plan->description(), 90) }}</p>
                    <dl class="spec">
                        <div><dt>RAM</dt><dd class="mono">{{ $plan->settings['memory'] ?? '—' }} MB</dd></div>
                        <div><dt>CPU</dt><dd class="mono">{{ $plan->settings['cpu'] ?? '—' }}%</dd></div>
                        <div><dt>SSD</dt><dd class="mono">{{ $plan->settings['disk'] ?? '—' }} MB</dd></div>
                    </dl>
                    <div class="pc-price" style="margin:8px 0 2px">
                        {{ $cyclePrice !== null ? \App\Services\BillingService::money($newPrice, false) : '—' }}
                        <small>{{ \App\Models\Currency::resolveDisplayCode() }} / {{ \App\Services\BillingService::cycleLabel($service->cycle) }}</small>
                    </div>
                    @if($newPrice > $oldPrice)
                        <p class="faint tiny" style="margin:0 0 12px">{{ __('Pay today (prorated):') }} <span class="mono" style="color:var(--amb)">{{ \App\Services\BillingService::moneyIn($diffInService, $svcCode) }}</span></p>
                        <form method="POST" action="{{ route('services.upgrade.store', $service) }}" data-submit-loading>
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $plan->id }}">
                            <input type="hidden" name="use_wallet" value="1">
                            <button class="btn block" type="submit">{{ __('Upgrade & pay difference') }}</button>
                        </form>
                    @else
                        <p class="faint tiny" style="margin:0 0 12px">{{ __('Not an upgrade — same price or lower.') }}</p>
                        <button class="btn ghost block" type="button" disabled>{{ __('Unavailable') }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="empty-state">
            <span class="es-ico">@include('partials.icon', ['name' => 'spark'])</span>
            <h2>{{ __('No other plans for this service type.') }}</h2>
            <p>{{ __('You are already on the best fit — or we have not published the next tier yet.') }}</p>
            <div class="es-actions"><a class="btn ghost" href="{{ route('services.show', $service) }}">{{ __('Back to service') }}</a></div>
        </div>
    @endif
</section>
@endsection
