@extends('admin.layout')
@section('title', __('Updates'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Updates') }}</h1>
        <p class="sub">{{ __('Check GitHub Releases and update Devliopay in one click without overwriting .env, storage, database, or custom extensions.') }}</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ $status['release_url'] }}" target="_blank" rel="noopener">{{ __('View on GitHub') }}</a>
        <form class="inline" method="POST" action="{{ route('admin.updates.check') }}" data-submit-loading>
            @csrf
            <button class="btn" type="submit">{{ __('Check for updates') }}</button>
        </form>
    </div>
</div>

<div class="kpis">
    <div class="kpi brand">
        <div class="lbl">{{ __('Current version') }}</div>
        <div class="val">v{{ $status['current_version'] }}</div>
        <div class="hint mono">{{ $status['repo'] }}</div>
    </div>
    <div class="kpi {{ $status['update_available'] ? 'warn' : ($status['ok'] ? 'ok' : 'bad') }}">
        <div class="lbl">{{ __('Latest release') }}</div>
        <div class="val">v{{ $status['latest_version'] }}</div>
        <div class="hint">
            @if(! $status['ok'])
                {{ __('Check failed') }}
            @elseif($status['update_available'])
                {{ __('Update available') }}
            @else
                {{ __('Up to date') }}
            @endif
        </div>
    </div>
    <div class="kpi">
        <div class="lbl">{{ __('Last checked') }}</div>
        <div class="val" style="font-size:1.15rem">
            {{ !empty($status['checked_at']) ? \Illuminate\Support\Carbon::parse($status['checked_at'])->format('Y-m-d H:i') : '—' }}
        </div>
        <div class="hint">{{ __('Cached for 30 minutes') }}</div>
    </div>
    <div class="kpi">
        <div class="lbl">{{ __('Last update') }}</div>
        <div class="val" style="font-size:1.15rem">
            @php($lastUpdated = \App\Models\Setting::get('system.last_updated_at'))
            {{ $lastUpdated ? \Illuminate\Support\Carbon::parse($lastUpdated)->format('Y-m-d H:i') : '—' }}
        </div>
        <div class="hint mono">{{ \App\Models\Setting::get('system.last_updated_tag') ?: __('Initial install') }}</div>
    </div>
</div>

@if(!empty($status['error']) && ! $status['ok'])
    <div class="alert" style="background:rgba(240,86,98,.09);border:1px solid rgba(240,86,98,.45);color:#ff9aa2">
        {{ $status['error'] }}
    </div>
@endif

@if(session('update_log'))
    <div class="card">
        <h2>{{ __('Latest update output') }}</h2>
        <pre class="mono" style="margin:0;white-space:pre-wrap;color:var(--mut);font-size:.82rem;line-height:1.65">{{ implode("\n", (array) session('update_log')) }}</pre>
    </div>
@endif

@if($status['update_available'])
    <div class="card" style="border-color:rgba(245,165,36,.45)">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px">
            <h2 style="margin:0">{{ $status['release_name'] ?: $status['latest_tag'] }} <span class="badge pending">{{ __('Update available') }}</span></h2>
            @if(!empty($status['published_at']))
                <small class="mut mono">{{ \Illuminate\Support\Carbon::parse($status['published_at'])->format('Y-m-d H:i') }}</small>
            @endif
        </div>

        @if(!empty($status['release_notes']))
            <div style="background:rgba(0,0,0,.3);border:1px solid var(--line);border-radius:12px;padding:14px 16px;margin-bottom:16px">
                <pre style="margin:0;white-space:pre-wrap;font-family:var(--sans);font-size:.87rem;line-height:1.65;color:var(--txt)">{{ $status['release_notes'] }}</pre>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.updates.apply') }}" data-confirm="{{ __('Download and install :tag now? Maintenance mode will turn on briefly during the update.', ['tag' => $status['latest_tag']]) }}" data-submit-loading>
            @csrf
            <div style="display:flex;gap:18px;flex-wrap:wrap;margin-bottom:12px">
                <label style="margin:0"><input type="checkbox" name="backup" value="1" checked> {{ __('Create database backup before updating') }}</label>
                <label style="margin:0"><input type="checkbox" name="composer" value="1" checked> {{ __('Run composer install after updating') }}</label>
            </div>
            <p class="mut" style="font-size:.82rem;margin:0 0 14px">{{ __('Protected paths that will never be overwritten: .env, storage/, database/*.sqlite, public/storage, and your custom extensions/themes.') }}</p>
            <button class="btn ok" type="submit">{{ __('Update to :tag', ['tag' => $status['latest_tag']]) }}</button>
        </form>
    </div>
@else
    <div class="card">
        <h2>{{ __('System status') }}</h2>
        <p class="mut" style="margin:0">{{ __('Your installation is up to date. When a new release is published on GitHub, it will appear right here with a one-click update button.') }}</p>
    </div>
@endif

<div class="card flat">
    <h2>{{ __('Environment checks') }}</h2>
    <table>
        <thead><tr><th scope="col">{{ __('Check') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Detail') }}</th></tr></thead>
        <tbody>
            @foreach($preflight as $row)
                <tr>
                    <td><b>{{ __($row['label']) }}</b></td>
                    <td><span class="badge {{ $row['ok'] ? 'active' : 'pending' }}">{{ $row['ok'] ? __('ready') : __('attention') }}</span></td>
                    <td class="mono mut" style="overflow-wrap:anywhere">{{ $row['detail'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="card flat">
    <h2>{{ __('Update history') }}</h2>
    <table>
        <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Versions') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('By') }}</th></tr></thead>
        <tbody>
            @forelse($history as $log)
                @php($meta = (array) ($log->meta ?? []))
                <tr>
                    <td class="mono mut">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                    <td class="mono">v{{ $meta['from'] ?? '?' }} → v{{ $meta['to'] ?? '?' }}</td>
                    <td><span class="badge {{ !empty($meta['ok']) ? 'active' : 'closed' }}">{{ !empty($meta['ok']) ? __('succeeded') : __('failed') }}</span></td>
                    <td>{{ $log->actor?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4"><div class="empty">{{ __('No updates applied from this panel yet.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
