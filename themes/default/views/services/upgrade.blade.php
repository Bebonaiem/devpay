@extends('account')

@section('title', __('Upgrade plan'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('Upgrade plan') }}</div>
    <h1>{{ $service->product->name() }} → ?</h1>
    <p class="mut">{{ __('You only pay the prorated difference for the remaining days. No reinstall, no downtime.') }}</p>
    @foreach($plans as $plan)
        @php($cyclePrice = $plan->priceFor($service->cycle)?->price)
        <div class="card lift" data-reveal>
            <div class="svc">
                <div class="grow">
                    <div class="nm" style="font-size:1.1rem">{{ $plan->name() }}</div>
                    <div class="sub">{{ \App\Services\BillingService::cycleLabel($service->cycle) }} · <span class="mono">{{ $cyclePrice !== null ? \App\Services\BillingService::money((float) $cyclePrice) : '—' }}</span></div>
                    <div class="sub mono">RAM {{ $plan->settings['memory'] ?? '—' }} · CPU {{ $plan->settings['cpu'] ?? '—' }}% · Disk {{ $plan->settings['disk'] ?? '—' }}</div>
                </div>
                <form method="POST" action="{{ route('services.upgrade.store', $service) }}">@csrf
                    <input type="hidden" name="product_id" value="{{ $plan->id }}">
                    <input type="hidden" name="use_wallet" value="1">
                    <button class="btn sm" type="submit">{{ __('Upgrade & pay difference') }}</button>
                </form>
            </div>
        </div>
    @endforeach
</section>
@endsection
