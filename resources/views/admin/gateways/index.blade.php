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
    @endforeach
</div>
@endsection
