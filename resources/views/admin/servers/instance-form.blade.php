@extends('admin.layout')
@section('title', $meta['name'])
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.servers.index') }}">{{ __('Servers') }}</a> / {{ $meta['name'] }} / {{ $instance->exists ? $instance->name : __('New instance') }}</div>
        <h1>{{ $meta['name'] }} <small class="mut mono">v{{ $meta['version'] }}</small></h1>
        <p class="sub">{{ __('Each instance has its own connection settings. Products can be bound to a specific instance.') }}</p>
    </div>
    @if($instance->exists)
        <div class="actions">
            <form class="inline" method="POST" action="{{ route('admin.servers.instances.test', [$slug, $instance->id]) }}">@csrf<button class="btn secondary" type="submit">{{ __('Test connection') }}</button></form>
            <form class="inline" method="POST" action="{{ route('admin.servers.instances.destroy', [$slug, $instance->id]) }}" data-confirm="{{ __('Delete this instance? Products bound to it fall back to the default connection.') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
        </div>
    @endif
</div>
<div class="split">
<div class="card">
    <h2>{{ __('Connection') }}</h2>
    <form method="POST" action="{{ $instance->exists ? route('admin.servers.instances.update', [$slug, $instance->id]) : route('admin.servers.instances.store', $slug) }}">
        @csrf @if($instance->exists) @method('PUT') @endif
        <label for="inst-name">{{ __('Instance name') }}</label>
        <input id="inst-name" type="text" name="name" required value="{{ old('name', $instance->name ?? '') }}" placeholder="{{ __('Production panel') }}">
        <label><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $instance->enabled ?? true))> {{ __('Enabled') }}</label>
        @foreach($fields as $field)
            <label for="srv-{{ $field['name'] }}">{{ $field['label'] }}@if(!empty($field['help'])) <small class="mut">({{ $field['help'] }})</small>@endif</label>
            @if(($field['type'] ?? '') === 'textarea')
                <textarea id="srv-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="4">{{ old($field['name'], $values[$field['name']] ?? '') }}</textarea>
            @elseif(($field['type'] ?? '') === 'select')
                <select id="srv-{{ $field['name'] }}" name="{{ $field['name'] }}">
                    @foreach(($field['options'] ?? []) as $oid => $olabel)
                        <option value="{{ $oid }}" @selected((string) old($field['name'], $values[$field['name']] ?? '') === (string) $oid)>{{ $olabel }}</option>
                    @endforeach
                </select>
            @else
                <input id="srv-{{ $field['name'] }}" type="{{ $field['type'] === 'password' ? 'password' : 'text' }}" name="{{ $field['name'] }}"
                    value="{{ ($field['type'] ?? '') === 'password' ? '' : old($field['name'], $values[$field['name']] ?? '') }}"
                    placeholder="{{ ($field['type'] ?? '') === 'password' ? __('•••••• (leave blank to keep)') : '' }}">
            @endif
        @endforeach
        <button class="btn" type="submit">{{ __('Save & test') }}</button>
    </form>
</div>
<aside class="help">
    <h3>{{ __('Live check') }}</h3>
    <p>{{ $test ?? __('Not tested.') }}</p>
    <h3>{{ __('Products use it') }}</h3>
    <p>{{ __('Bind products to this instance from the product form — purchases then provision through these credentials.') }}</p>
</aside>
</div>
@endsection
