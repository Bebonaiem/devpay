@extends('admin.layout')
@section('title', __('Package Manager'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Extensions') }}</h1>
        <p class="sub">{{ __('Upload any Extension, Server, or Gateway zip. The system detects its type automatically and holds it on the server until you choose to install or delete it.') }}</p>
    </div>
</div>

<div class="card" style="max-width:740px">
    <h2>{{ __('Upload package') }}</h2>
    <p class="mut" style="margin-top:-6px">{{ __('Uploading does not install automatically — you will see the detected type and can Install or Delete it below.') }}</p>
    <form method="POST" action="{{ route('admin.extensions.upload') }}" enctype="multipart/form-data" data-submit-loading>
        @csrf
        <label for="ext-file">{{ __('Package zip (Extension, Server, or Gateway)') }}</label>
        <input id="ext-file" type="file" name="extension" accept=".zip" required>
        @if($errors->has('extension'))<div class="small" style="color:var(--bad);margin-bottom:10px">{{ $errors->first('extension') }}</div>@endif
        <button class="btn" type="submit">{{ __('Upload to server') }}</button>
    </form>
</div>

<div class="card">
    <h2>{{ __('Uploaded packages awaiting installation') }} <span class="badge">{{ $staged->count() }}</span></h2>
    @forelse($staged as $pkg)
        @php
            $typeLabel = match ($pkg['type']) {
                'server' => __('Server'),
                'gateway' => __('Gateway'),
                default => __('Extension'),
            };
            $typeBadge = match ($pkg['type']) {
                'server' => 'answered',
                'gateway' => 'pending',
                default => 'active',
            };
            $sizeKb = max(1, (int) round(((int) ($pkg['size'] ?? 0)) / 1024));
        @endphp
        <div class="ext" style="flex-wrap:wrap">
            <div class="logo">{{ mb_substr($pkg['name'], 0, 1) }}</div>
            <div class="grow">
                <b style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    {{ $pkg['name'] }}
                    <small class="mut mono">v{{ $pkg['version'] }}</small>
                    <span class="badge {{ $typeBadge }}">{{ $typeLabel }}</span>
                    @if(!empty($pkg['updating']))
                        <span class="badge pending">{{ __('Update (installed v:ver)', ['ver' => $pkg['installed_version'] ?: '—']) }}</span>
                    @endif
                </b>
                <small>
                    {{ __('by :author', ['author' => $pkg['author'] ?: '—']) }}
                    · <code>{{ $pkg['slug'] }}</code>
                    · <span class="mono">{{ $pkg['filename'] }}</span> ({{ $sizeKb }} KB)
                    · {{ __('Destination') }}: <code>{{ $pkg['target_path'] }}</code>
                </small>
            </div>
            <div style="display:flex;gap:8px;align-items:center">
                <form class="inline" method="POST" action="{{ route('admin.extensions.staged.install', $pkg['id']) }}" data-submit-loading>
                    @csrf
                    <button class="btn ok" type="submit">{{ !empty($pkg['updating']) ? __('Update') : __('Install') }}</button>
                </form>
                <form class="inline" method="POST" action="{{ route('admin.extensions.staged.destroy', $pkg['id']) }}" data-confirm="{{ __('Delete this uploaded package from the server?') }}">
                    @csrf
                    @method('DELETE')
                    <button class="btn danger" type="submit">{{ __('Delete') }}</button>
                </form>
            </div>
        </div>
    @empty
        <div class="empty">{{ __('No uploaded packages waiting to be installed.') }}</div>
    @endforelse
</div>

<div class="grid2">
    <div class="card">
        <h2>{{ __('Installed Gateways') }} <span class="badge">{{ $gateways->count() }}</span></h2>
        @forelse($gateways as $gw)
            <div class="ext">
                <div class="logo">{{ mb_substr($gw['name'], 0, 1) }}</div>
                <div class="grow">
                    <b>{{ $gw['name'] }} <small class="mut mono">v{{ $gw['version'] }}</small></b>
                    <small><code>{{ $gw['slug'] }}</code>@if($gw['builtin']) · {{ __('Built-in') }}@endif</small>
                </div>
                <span class="badge {{ $gw['enabled'] ? 'active' : 'closed' }}">{{ $gw['enabled'] ? __('enabled') : __('disabled') }}</span>
                <a class="btn secondary" href="{{ route('admin.gateways.edit', $gw['slug']) }}">{{ __('Configure') }}</a>
                @unless($gw['builtin'])
                    <form class="inline" method="POST" action="{{ route('admin.extensions.installed.destroy', ['type' => 'gateway', 'slug' => $gw['slug']]) }}" data-confirm="{{ __('Delete this gateway and its files from the server?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
                @endunless
            </div>
        @empty
            <div class="empty">{{ __('No gateways installed.') }}</div>
        @endforelse
    </div>

    <div class="card">
        <h2>{{ __('Installed Servers') }} <span class="badge">{{ $servers->count() }}</span></h2>
        @forelse($servers as $srv)
            <div class="ext">
                <div class="logo">{{ mb_substr($srv['name'], 0, 1) }}</div>
                <div class="grow">
                    <b>{{ $srv['name'] }} <small class="mut mono">v{{ $srv['version'] }}</small></b>
                    <small><code>{{ $srv['slug'] }}</code>@if($srv['builtin']) · {{ __('Built-in') }}@endif</small>
                </div>
                <span class="badge {{ $srv['enabled'] ? 'active' : 'closed' }}">{{ $srv['enabled'] ? __('enabled') : __('disabled') }}</span>
                <a class="btn secondary" href="{{ route('admin.servers.edit', $srv['slug']) }}">{{ __('Configure') }}</a>
                @unless($srv['builtin'])
                    <form class="inline" method="POST" action="{{ route('admin.extensions.installed.destroy', ['type' => 'server', 'slug' => $srv['slug']]) }}" data-confirm="{{ __('Delete this server driver and its files from the server?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
                @endunless
            </div>
        @empty
            <div class="empty">{{ __('No servers installed.') }}</div>
        @endforelse
    </div>
</div>

<div class="card">
    <h2>{{ __('Installed Extensions') }} <span class="badge">{{ $extensions->count() }}</span></h2>
    @forelse($extensions as $ext)
        <div class="ext">
            <div class="logo">{{ mb_substr($ext['name'], 0, 1) }}</div>
            <div class="grow">
                <b>{{ $ext['name'] }} <small class="mut mono">v{{ $ext['version'] }}</small></b>
                <small>{{ __('by :author', ['author' => $ext['author'] ?: '—']) }} · <code>{{ $ext['slug'] }}</code></small>
            </div>
            <span class="badge {{ $ext['enabled'] ? 'active' : 'closed' }}">{{ $ext['enabled'] ? __('enabled') : __('disabled') }}</span>
            <form class="inline" method="POST" action="{{ route('admin.extensions.toggle', $ext['slug']) }}">@csrf<button class="btn secondary" type="submit">{{ $ext['enabled'] ? __('Disable') : __('Enable') }}</button></form>
            <form class="inline" method="POST" action="{{ route('admin.extensions.destroy', $ext['slug']) }}" data-confirm="{{ __('Delete this extension and its files?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
        </div>
    @empty
        <div class="empty">{{ __('No other extensions installed yet.') }}</div>
    @endforelse
</div>
@endsection
