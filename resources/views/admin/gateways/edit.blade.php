@extends('admin.layout')
@section('title', $meta['name'])
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.gateways.index') }}">{{ __('Gateways') }}</a> / {{ $meta['name'] }}</div>
        <h1>{{ $meta['name'] }} <small class="mut mono">v{{ $meta['version'] }}</small></h1>
        <p class="sub">{{ __('Keys, connection, and the auto-created webhook — all in one place.') }}</p>
    </div>
    <div class="actions">
        <form class="inline" method="POST" action="{{ route('admin.gateways.test', $slug) }}">@csrf<button class="btn secondary" type="submit">{{ __('Test connection') }}</button></form>
        @if($extra)
            <form class="inline" method="POST" action="{{ route('admin.gateways.webhook-auto', $slug) }}" data-confirm="{{ __('Create a fresh webhook endpoint in :gateway and store its secret automatically?', ['gateway' => $meta['name']]) }}">@csrf<button class="btn" type="submit">{{ __('Auto-create webhook + secret') }}</button></form>
        @endif
    </div>
</div>

@if($extra)
    @php($whHost = parse_url($extra['webhook_url'], PHP_URL_HOST) ?: '')
    @php($whLocal = in_array($whHost, ['localhost', '127.0.0.1', '[::1]'], true) || ! str_starts_with($extra['webhook_url'], 'https://'))
    @if($whLocal)
        <div class="alert" style="background:rgba(245,165,36,.1);border:1px solid rgba(245,165,36,.4)">
            <b>{{ __('Heads up:') }}</b> {{ __('Stripe cannot deliver webhooks to :url (not a public HTTPS URL).', ['url' => $extra['webhook_url']]) }}
            {{ __('Payments still complete — the success page verifies them directly — but for instant local testing run :cmd.', ['cmd' => 'stripe listen --forward-to '.$extra['webhook_url']]) }}
            <br><code style="display:block;margin-top:8px;white-space:normal">stripe listen --forward-to {{ $extra['webhook_url'] }} --events checkout.session.completed,charge.refunded</code>
        </div>
    @endif
    <dl class="def">
        <div><dt>{{ __('Webhook URL') }}</dt><dd class="mono" style="font-size:.78rem;overflow-wrap:anywhere">{{ $extra['webhook_url'] }}</dd></div>
        <div><dt>{{ __('Endpoint') }}</dt><dd class="mono">{{ $extra['status']['endpoint_id'] ?? '—' }}</dd></div>
        <div><dt>{{ __('Secret') }}</dt><dd><span class="badge {{ $extra['status']['secret_set'] ? 'active' : 'closed' }}">{{ $extra['status']['secret_set'] ? __('stored') : __('missing') }}</span></dd></div>
        <div><dt>{{ __('Events') }}</dt><dd class="mono" style="font-size:.78rem">{{ implode(', ', $extra['events']) }}</dd></div>
    </dl>
    <div class="card">
        <h2>{{ __('Restricted key permissions') }} <small class="mut">({{ __('Stripe Dashboard → API keys → Create restricted key') }})</small></h2>
        <p class="mut">{{ __('Start the key with no permissions, then grant Write on exactly these resources (Write includes Read):') }}</p>
        <table>
            <thead><tr><th scope="col">{{ __('Resource') }}</th><th scope="col">{{ __('Permission') }}</th><th scope="col">{{ __('Used for') }}</th></tr></thead><tbody>
            <tr><td>Checkout Sessions</td><td><span class="badge">Write</span></td><td class="mut">{{ __('Creating payment + card-setup sessions') }}</td></tr>
            <tr><td>Setup Intents</td><td><span class="badge">Write</span></td><td class="mut">{{ __('Reading back saved cards') }}</td></tr>
            <tr><td>PaymentIntents</td><td><span class="badge">Write</span></td><td class="mut">{{ __('Charging saved cards (auto-renewal)') }}</td></tr>
            <tr><td>Webhook Endpoints</td><td><span class="badge">Write</span></td><td class="mut">{{ __('Connection test + auto-created webhook') }}</td></tr>
            <tr><td>Refunds</td><td><span class="badge">Write</span></td><td class="mut">{{ __('Refunding paid invoices from the panel') }}</td></tr>
        </tbody></table>
    </div>
@endif

<div class="card" style="max-width:680px">
    <h2>{{ __('Keys') }}</h2>
    <form method="POST" action="{{ route('admin.gateways.update', $slug) }}">
        @csrf @method('PUT')
        <label><input type="checkbox" name="enabled" value="1" @checked($meta['enabled'])> {{ __('Enabled') }}</label>
        @foreach($meta['fields'] as $field)
            <label for="gw-{{ $field['name'] }}">{{ $field['label'] }}@if(!empty($field['help'])) <small class="mut">({{ $field['help'] }})</small>@endif</label>
            @if(($field['type'] ?? '') === 'textarea')
                <textarea id="gw-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="4">{{ old($field['name'], $values[$field['name']] ?? '') }}</textarea>
            @elseif(($field['type'] ?? '') === 'select')
                <select id="gw-{{ $field['name'] }}" name="{{ $field['name'] }}">
                    @foreach(($field['options'] ?? []) as $optValue => $optLabel)
                        <option value="{{ $optValue }}" @selected((string) old($field['name'], $values[$field['name']] ?? ($field['default'] ?? '')) === (string) $optValue)>{{ $optLabel }}</option>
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
