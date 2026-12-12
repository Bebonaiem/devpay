@extends('layout')

@section('title', __('Status'))

@section('content')
@php($offline = collect($nodes)->where('online', false)->count())
<section class="section" style="padding-top:34px">
    <div class="page-head">
        <div class="ph-main">
            <div class="kicker">{{ __('Status') }}</div>
            <h1>{{ $offline ? __('Some systems need attention.') : __('All systems nominal.') }}</h1>
            <p class="sub">{{ __('Live node health, refreshed every 5 minutes.') }}</p>
        </div>
        <div class="ph-actions">
            <span class="pill {{ $offline ? 'bad' : 'ok' }}">{{ $offline ? trans_choice('{1} :n node offline|[2,*] :n nodes offline', $offline, ['n' => $offline]) : __('Operational') }}</span>
        </div>
    </div>

    <div class="status-hero {{ $offline ? 'bad' : '' }}" data-reveal>
        <span class="sh-ico">@include('partials.icon', ['name' => $offline ? 'alert' : 'check-circle'])</span>
        <div class="grow">
            <h3>{{ $offline ? __('Degraded performance') : __('Everything is running') }}</h3>
            <div class="small mut">{{ __('Live node health checks run continuously; results refresh every 5 minutes.') }}</div>
        </div>
        <span class="mono faint" style="font-size:.8rem">{{ now()->format('Y-m-d H:i') }}</span>
    </div>

    <div class="grid" style="margin-top:22px">
        @forelse($nodes as $node)
            <div class="card" data-reveal>
                <div class="between" style="margin-bottom:6px">
                    <div class="row-flex" style="gap:9px">
                        <span class="led {{ $node['online'] ? 'ok' : 'bad' }}"></span>
                        <strong style="font-size:1.05rem">{{ $node['node'] }}</strong>
                    </div>
                    <span class="pill {{ $node['online'] ? 'ok' : 'bad' }}">{{ $node['online'] ? __('Online') : __('Offline') }}</span>
                </div>
                <div class="faint tiny mono">{{ $node['server'] ?? '' }}@if(! empty($node['detail'])) · {{ $node['detail'] }}@endif</div>
                <div class="between" style="margin-top:10px">
                    <span class="faint tiny">{{ __('Current status') }}</span>
                    <span class="mono tiny">{{ $node['online'] ? __('Operational') : __('Investigating') }}</span>
                </div>
            </div>
        @empty
            <div style="grid-column:1/-1">
                <div class="empty-state">
                    <span class="es-ico">@include('partials.icon', ['name' => 'server'])</span>
                    <h3>{{ __('No nodes configured yet.') }}</h3>
                    <p>{{ __('Once a panel is connected, its nodes show up here automatically.') }}</p>
                </div>
            </div>
        @endforelse
    </div>

    <div class="cta-band" data-reveal>
        <h2>{{ __('Something looks off?') }}</h2>
        <p class="mut">{{ __('Open a ticket — on-call humans, not bots.') }}</p>
        <a class="btn" href="{{ route('tickets.create') }}">{{ __('Get help') }}</a>
    </div>
</section>
@endsection
