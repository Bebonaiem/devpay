@extends('admin.layout')
@section('title', __('Servers'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Extensions') }}</div>
        <h1>{{ __('Server integrations') }}</h1>
        <p class="sub">{{ __('Drop a folder into :dir — panels plug in automatically.', ['dir' => 'Servers/']) }}</p>
    </div>
</div>
<div class="card">
    @foreach($servers as $srv)
        <div class="ext">
            <div class="logo">{{ mb_substr($srv['name'], 0, 1) }}</div>
            <div class="grow">
                <b>{{ $srv['name'] }} <small class="mut mono">v{{ $srv['version'] }}</small></b>
                <small>{{ __('by :author', ['author' => $srv['author'] ?: '—']) }} · <code>{{ $srv['slug'] }}</code></small>
            </div>
            <span class="badge {{ $srv['enabled'] ? 'active' : 'closed' }}">{{ $srv['enabled'] ? __('enabled') : __('disabled') }}</span>
            <form class="inline" method="POST" action="{{ route('admin.servers.test', $srv['slug']) }}">@csrf<button class="btn secondary" type="submit">{{ __('Test connection') }}</button></form>
            <a class="btn secondary" href="{{ route('admin.servers.edit', $srv['slug']) }}">{{ __('Configure') }}</a>
        </div>
        @foreach($instancesBySlug[$srv['slug']] ?? [] as $inst)
            <div class="ext" style="margin-inline-start:26px">
                <div class="logo">{{ mb_substr($inst->name, 0, 1) }}</div>
                <div class="grow">
                    <b>{{ $inst->name }}</b>
                    <small><code>{{ $srv['slug'] }}</code></small>
                </div>
                <span class="badge {{ $inst->enabled ? 'active' : 'closed' }}">{{ $inst->enabled ? __('enabled') : __('disabled') }}</span>
                <form class="inline" method="POST" action="{{ route('admin.servers.instances.test', [$srv['slug'], $inst->id]) }}">@csrf<button class="btn secondary" type="submit">{{ __('Test connection') }}</button></form>
                <a class="btn secondary" href="{{ route('admin.servers.instances.edit', [$srv['slug'], $inst->id]) }}">{{ __('Configure') }}</a>
                <form class="inline" method="POST" action="{{ route('admin.servers.instances.destroy', [$srv['slug'], $inst->id]) }}" data-confirm="{{ __('Delete this instance? Products bound to it fall back to the default connection.') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
            </div>
        @endforeach
        <div style="padding:6px 2px 12px"><a class="btn ghost sm" href="{{ route('admin.servers.instances.create', $srv['slug']) }}">+ {{ __('New instance') }}</a></div>
    @endforeach
</div>
@endsection
