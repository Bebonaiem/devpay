@extends('admin.layout')
@section('title', __('Gateways'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Extensions') }}</div>
        <h1>{{ __('Payment gateways') }}</h1>
        <p class="sub">{{ __('Drop a folder into :dir — it appears here, no code changes.', ['dir' => 'gateways/']) }}</p>
    </div>
</div>
<div class="card">
    @foreach($gateways as $gw)
        <div class="ext">
            <div class="logo">{{ mb_substr($gw['name'], 0, 1) }}</div>
            <div class="grow">
                <b>{{ $gw['name'] }} <small class="mut mono">v{{ $gw['version'] }}</small></b>
                <small>{{ __('by :author', ['author' => $gw['author'] ?: '—']) }} · <code>{{ $gw['slug'] }}</code></small>
            </div>
            <span class="badge {{ $gw['enabled'] ? 'active' : 'closed' }}">{{ $gw['enabled'] ? __('enabled') : __('disabled') }}</span>
            <a class="btn secondary" href="{{ route('admin.gateways.edit', $gw['slug']) }}">{{ __('Configure') }}</a>
        </div>
        @foreach($instancesBySlug[$gw['slug']] ?? [] as $inst)
            <div class="ext" style="margin-inline-start:26px">
                <div class="logo">{{ mb_substr($inst->name, 0, 1) }}</div>
                <div class="grow">
                    <b>{{ $inst->name }}</b>
                    <small><code>{{ $gw['slug'] }}</code></small>
                </div>
                <span class="badge {{ $inst->enabled ? 'active' : 'closed' }}">{{ $inst->enabled ? __('enabled') : __('disabled') }}</span>
                <form class="inline" method="POST" action="{{ route('admin.gateways.instances.test', [$gw['slug'], $inst->id]) }}">@csrf<button class="btn secondary" type="submit">{{ __('Test connection') }}</button></form>
                <a class="btn secondary" href="{{ route('admin.gateways.instances.edit', [$gw['slug'], $inst->id]) }}">{{ __('Configure') }}</a>
                <form class="inline" method="POST" action="{{ route('admin.gateways.instances.destroy', [$gw['slug'], $inst->id]) }}" data-confirm="{{ __('Delete this instance? New checkouts will no longer offer it.') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
            </div>
        @endforeach
        <div style="padding:6px 2px 12px"><a class="btn ghost sm" href="{{ route('admin.gateways.instances.create', $gw['slug']) }}">+ {{ __('New instance') }}</a></div>
    @endforeach
</div>
@endsection
