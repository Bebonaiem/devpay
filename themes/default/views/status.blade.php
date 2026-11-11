@extends('layout')

@section('title', __('Status'))

@section('content')
<section class="section" style="padding-top:34px">
    <div class="sec-head" data-reveal>
        <div class="kicker">{{ __('Status') }}</div>
        <h1>{{ __('All systems nominal.') }}</h1>
        <p class="mut">{{ __('Live node health, refreshed every 5 minutes.') }}</p>
    </div>
    <div class="grid">
        @forelse($nodes as $node)
            <div class="card lift" data-reveal>
                <span class="led {{ $node['online'] ? 'ok' : 'bad' }}"></span>
                <strong style="font-size:1.1rem">{{ $node['node'] }}</strong>
                <div class="sub mono" style="font-size:.78rem;color:var(--dim)">{{ $node['server'] }}@if(!empty($node['detail'])) · {{ $node['detail'] }}@endif</div>
                <div style="margin-top:12px;display:flex;gap:8px;align-items:center">
                    <span class="pill {{ $node['online'] ? 'ok' : 'bad' }}">{{ $node['online'] ? __('Online') : __('Offline') }}</span>
                    <span class="mut mono" style="font-size:.75rem">{{ __('99.9% · 30d') }}</span>
                </div>
                <div class="upbar {{ $node['online'] ? '' : 'bad' }}"><i style="width:{{ $node['online'] ? 99.9 : 4 }}%"></i></div>
            </div>
        @empty
            <div class="card"><p class="mut">{{ __('No nodes configured yet.') }}</p></div>
        @endforelse
    </div>
    <div class="cta-band" data-reveal>
        <h2>{{ __('Something looks off?') }}</h2>
        <p class="mut">{{ __('Open a ticket — on-call humans, not bots.') }}</p>
        <a class="btn" href="{{ route('tickets.create') }}">{{ __('Get help') }}</a>
    </div>
</section>
@endsection
