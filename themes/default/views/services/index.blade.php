@extends('account')

@section('title', __('My Services'))

@section('content')
<section class="section" style="padding-top:30px">
    <div class="kicker">{{ __('My Services') }}</div>
    <h1>{{ __('Your fleet, at a glance.') }}</h1>
    <p class="mut">{{ __('Green means playing. Amber means act now.') }}</p>
    <div class="tblwrap" style="margin-top:20px" data-reveal>
        <table class="tbl">
            <thead><tr><th>{{ __('Service') }}</th><th>{{ __('Cycle') }}</th><th>{{ __('Status') }}</th><th>{{ __('Expires') }}</th><th></th></tr></thead>
            <tbody>
            @forelse($services as $service)
                <tr>
                    <td data-th="{{ __('Service') }}">
                        <span class="led {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : 'off') }}"></span>
                        <strong>{{ $service->properties['server_name'] ?? $service->product->name() }}</strong>
                        <div class="sub mono" style="font-size:.75rem;color:var(--dim)">
                            #{{ $service->id }} · {{ $service->product->name() }}
                            @if(!empty($service->properties['connection']))
                                · <span style="color:var(--amb)">{{ $service->properties['connection'] }}</span>
                            @endif
                        </div>
                    </td>
                    <td data-th="{{ __('Cycle') }}">{{ \App\Services\BillingService::cycleLabel($service->cycle) }}</td>
                    <td data-th="{{ __('Status') }}"><span class="pill {{ $service->status === 'active' ? 'ok' : ($service->status === 'suspended' ? 'bad' : '') }}">{{ $service->status }}</span></td>
                    <td data-th="{{ __('Expires') }}" class="mono">{{ $service->expires_at?->format('Y-m-d') ?? '—' }}</td>
                    <td class="no-th"><a class="btn dark sm" href="{{ route('services.show', $service) }}">{{ __('Manage') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;padding:34px;color:var(--dim)">{{ __('No services yet.') }} <a href="{{ route('shop.index') }}">{{ __('Browse plans') }}</a></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $services->links() }}
</section>
@endsection
