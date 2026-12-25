@extends('admin.layout')
@section('title', $meta['name'])
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.gateways.index') }}">{{ __('Gateways') }}</a> / {{ $meta['name'] }} / {{ $instance->exists ? $instance->name : __('New instance') }}</div>
        <h1>{{ $meta['name'] }} <small class="mut mono">v{{ $meta['version'] }}</small></h1>
        <p class="sub">{{ __('Each instance has its own keys. Customers pick an instance at checkout; invoices remember the instance they were paid through.') }}</p>
    </div>
    @if($instance->exists)
        <div class="actions">
            <form class="inline" method="POST" action="{{ route('admin.gateways.instances.test', [$slug, $instance->id]) }}">@csrf<button class="btn secondary" type="submit">{{ __('Test connection') }}</button></form>
            @if($extra)
                <form class="inline" method="POST" action="{{ route('admin.gateways.instances.webhook-auto', [$slug, $instance->id]) }}" data-confirm="{{ __('Create a fresh webhook endpoint in Stripe and store its secret automatically?') }}">@csrf<button class="btn" type="submit">{{ __('Auto-create webhook + secret') }}</button></form>
            @endif
            <form class="inline" method="POST" action="{{ route('admin.gateways.instances.destroy', [$slug, $instance->id]) }}" data-confirm="{{ __('Delete this instance? New checkouts will no longer offer it.') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
        </div>
    @endif
</div>

@if($extra ?? null)
    <dl class="def">
        <div><dt>{{ __('Webhook URL') }}</dt><dd class="mono" style="font-size:.78rem;word-break:break-all">{{ $extra['webhook_url'] }}</dd></div>
        <div><dt>{{ __('Endpoint') }}</dt><dd class="mono">{{ $extra['status']['endpoint_id'] ?? '—' }}</dd></div>
        <div><dt>{{ __('Secret') }}</dt><dd><span class="badge {{ $extra['status']['secret_set'] ? 'active' : 'closed' }}">{{ $extra['status']['secret_set'] ? __('stored') : __('missing') }}</span></dd></div>
        <div><dt>{{ __('Events') }}</dt><dd class="mono" style="font-size:.78rem">{{ implode(', ', $extra['events']) }}</dd></div>
    </dl>
@endif

<div class="card" style="max-width:680px">
    <h2>{{ __('Keys') }}</h2>
    <form method="POST" action="{{ $instance->exists ? route('admin.gateways.instances.update', [$slug, $instance->id]) : route('admin.gateways.instances.store', $slug) }}">
        @csrf @if($instance->exists) @method('PUT') @endif
        <label for="inst-name">{{ __('Instance name') }}</label>
        <input id="inst-name" type="text" name="name" required value="{{ old('name', $instance->name ?? '') }}" placeholder="{{ __('Stripe (live)') }}">
        <label><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $instance->enabled ?? true))> {{ __('Enabled') }}</label>
        @foreach($meta['fields'] as $field)
            <label for="gw-{{ $field['name'] }}">{{ $field['label'] }}@if(!empty($field['help'])) <small class="mut">({{ $field['help'] }})</small>@endif</label>
            @if(($field['type'] ?? '') === 'textarea')
                <textarea id="gw-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="4">{{ old($field['name'], $values[$field['name']] ?? '') }}</textarea>
            @elseif(($field['type'] ?? '') === 'select')
                <select id="gw-{{ $field['name'] }}" name="{{ $field['name'] }}">
                    @foreach(($field['options'] ?? []) as $oid => $olabel)
                        <option value="{{ $oid }}" @selected((string) old($field['name'], $values[$field['name']] ?? '') === (string) $oid)>{{ $olabel }}</option>
                    @endforeach
                </select>
            @else
                <input id="gw-{{ $field['name'] }}" type="{{ $field['type'] === 'password' ? 'password' : 'text' }}" name="{{ $field['name'] }}"
                    value="{{ ($field['type'] ?? '') === 'password' ? '' : old($field['name'], $values[$field['name']] ?? '') }}"
                    placeholder="{{ ($field['type'] ?? '') === 'password' ? __('•••••• (leave blank to keep)') : '' }}">
            @endif
        @endforeach
        <button class="btn" type="submit">{{ __('Save keys') }}</button>
    </form>
</div>
@endsection
