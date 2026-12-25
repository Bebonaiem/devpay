@extends('admin.layout')
@section('title', $meta['name'])
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.servers.index') }}">{{ __('Servers') }}</a> / {{ $meta['name'] }}</div>
        <h1>{{ $meta['name'] }} <small class="mut mono">v{{ $meta['version'] }}</small></h1>
    </div>
    <div class="actions">
        <form class="inline" method="POST" action="{{ route('admin.servers.test', $slug) }}">@csrf<button class="btn secondary" type="submit">{{ __('Test connection') }}</button></form>
    </div>
</div>
<div class="split">
<div class="card">
    <h2>{{ __('Connection') }}</h2>
    <form method="POST" action="{{ route('admin.servers.update', $slug) }}">
        @csrf @method('PUT')
        <label><input type="checkbox" name="enabled" value="1" @checked($meta['enabled'])> {{ __('Enabled') }}</label>
        @foreach($fields as $field)
            <label for="srv-{{ $field['name'] }}">{{ $field['label'] }}@if(!empty($field['help'])) <small class="mut">({{ $field['help'] }})</small>@endif</label>
            @if(($field['type'] ?? '') === 'textarea')
                <textarea id="srv-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="4">{{ old($field['name'], $values[$field['name']] ?? '') }}</textarea>
            @elseif(($field['type'] ?? '') === 'select')
                <select id="srv-{{ $field['name'] }}" name="{{ $field['name'] }}">
                    @foreach(($field['options'] ?? []) as $optValue => $optLabel)
                        <option value="{{ $optValue }}" @selected((string) old($field['name'], $values[$field['name']] ?? ($field['default'] ?? '')) === (string) $optValue)>{{ $optLabel }}</option>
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
    <p>{{ __('Once connected, nest / egg / node IDs appear live inside the product form — assign this server to any product.') }}</p>
</aside>
</div>
@endsection
