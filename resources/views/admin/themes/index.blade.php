@extends('admin.layout')
@section('title', __('Themes'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Extensions') }}</div>
        <h1>{{ __('Themes') }}</h1>
        <p class="sub">{{ __('Drop a folder into :dir — it appears here, activate with one click.', ['dir' => 'themes/']) }}</p>
    </div>
    <div class="actions">
        @role('admin')<a class="btn secondary" href="{{ route('admin.developer-docs.index') }}">{{ __('Developer docs') }}</a>@endrole
    </div>
</div>

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Installed themes') }}</div><div class="val">{{ $stats['total'] }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Active theme') }}</div><div class="val" style="font-size:1.3rem">{{ $stats['active_name'] }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Total Blade views') }}</div><div class="val">{{ $stats['total_views'] }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Total size') }}</div><div class="val" style="font-size:1.3rem">{{ number_format($stats['total_size_kb']) }} KB</div></div>
</div>

<div class="card">
    <form class="search" method="GET" action="{{ route('admin.themes.index') }}" style="display:flex;gap:8px;max-width:460px">
        <input name="q" value="{{ $q }}" placeholder="{{ __('Search theme name, slug, or author…') }}" aria-label="{{ __('Search themes') }}" style="margin:0">
        <button class="btn secondary" type="submit">{{ __('Search') }}</button>
    </form>
</div>

<div class="grid3">
    @forelse($themes as $theme)
        <div class="card" style="{{ $theme['active'] ? 'border-color:var(--amb)' : '' }}">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <h2 style="margin:0">{{ $theme['name'] }}</h2>
                @if($theme['active'])<span class="badge active">{{ __('active') }}</span>@endif
            </div>
            <p class="mut mono" style="font-size:.78rem">v{{ $theme['version'] }} · {{ __('by :author', ['author' => $theme['author'] ?: '—']) }} · <code>{{ $theme['slug'] }}</code></p>
            <p class="mut" style="font-size:.82rem;margin:0 0 12px">
                {{ $theme['views_count'] }} {{ __('views') }} · {{ $theme['assets_count'] }} {{ __('assets') }} · {{ $theme['size_kb'] }} KB
            </p>
            @unless($theme['active'])
                @role('admin')<form class="inline" method="POST" action="{{ route('admin.themes.activate', $theme['slug']) }}">@csrf<button class="btn" type="submit">{{ __('Activate') }}</button></form>@endrole
            @endunless
        </div>
    @empty
        <div class="card" style="grid-column:1/-1"><div class="empty">{{ __('No themes match your search.') }}</div></div>
    @endforelse
</div>
@endsection
