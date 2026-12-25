@extends('admin.layout')
@section('title', __('OAuth clients'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('OAuth clients') }}</h1>
        <p class="sub">{{ __('Manage machine-to-machine API clients, rotate secrets, or revoke access across all accounts.') }}</p>
    </div>
</div>

@if(session('oauth_client_once'))
    @php($created = session('oauth_client_once'))
    <div class="card" style="border-color:rgba(61,220,132,.5)">
        <h2>{{ __('OAuth client credentials (secret shown once)') }}</h2>
        <p class="mut" style="margin:0 0 8px">{{ $created['name'] }} · {{ $created['owner'] }}</p>
        <div style="margin-bottom:8px">
            <small class="mut">{{ __('Client ID') }}</small>
            <code class="mono" style="display:block;padding:8px 12px;word-break:break-all;user-select:all">{{ $created['client_id'] }}</code>
        </div>
        <div>
            <small class="mut">{{ __('Client secret') }}</small>
            <code class="mono" style="display:block;padding:8px 12px;word-break:break-all;user-select:all">{{ $created['secret'] }}</code>
        </div>
    </div>
@endif

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Total clients') }}</div><div class="val">{{ $stats['total'] }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Active clients') }}</div><div class="val">{{ $stats['active'] }}</div></div>
    <div class="kpi {{ $stats['expired'] > 0 ? 'warn' : '' }}"><div class="lbl">{{ __('Expired clients') }}</div><div class="val">{{ $stats['expired'] }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Active tokens') }}</div><div class="val">{{ $stats['tokens'] }}</div></div>
</div>

<div class="card" style="max-width:740px">
    <h2>{{ __('Create OAuth client') }}</h2>
    <form method="POST" action="{{ route('admin.oauth-clients.store') }}" data-submit-loading>
        @csrf
        <div class="grid2">
            <div>
                <label for="oc-email">{{ __('Owner email') }}</label>
                <input id="oc-email" type="email" name="email" required value="{{ old('email', auth()->user()->email) }}">
            </div>
            <div>
                <label for="oc-name">{{ __('Client name') }}</label>
                <input id="oc-name" type="text" name="name" required placeholder="Billing sync service">
            </div>
        </div>
        <label for="oc-expires">{{ __('Expiration') }}</label>
        <select id="oc-expires" name="expires" style="max-width:240px">
            <option value="never">{{ __('never') }}</option>
            <option value="30days">{{ __('30 days') }}</option>
            <option value="90days">{{ __('90 days') }}</option>
        </select>
        <label style="margin-top:8px">{{ __('Abilities') }}</label>
        <div style="display:flex;gap:14px;flex-wrap:wrap;margin:6px 0 14px">
            @foreach($abilities as $ab)
                <label style="margin:0"><input type="checkbox" name="abilities[]" value="{{ $ab }}" @checked(in_array($ab, ['invoices:read', 'services:read'], true))> <code class="mono">{{ $ab }}</code></label>
            @endforeach
        </div>
        <button class="btn" type="submit">{{ __('Create OAuth client') }}</button>
    </form>
</div>

<div class="card flat">
    <div class="toolbar" style="padding:16px 20px 0">
        <form class="search" method="GET" action="{{ route('admin.oauth-clients.index') }}">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search client name, ID, or owner email…') }}" aria-label="{{ __('Search OAuth clients') }}">
            <button class="btn secondary" type="submit">{{ __('Search') }}</button>
        </form>
        <span class="count">{{ __(':n found', ['n' => $clients->total()]) }}</span>
    </div>
    <table>
        <thead>
            <tr>
                <th scope="col">#</th>
                <th scope="col">{{ __('Client') }}</th>
                <th scope="col">{{ __('Owner') }}</th>
                <th scope="col">{{ __('Abilities') }}</th>
                <th scope="col">{{ __('Last used') }}</th>
                <th scope="col">{{ __('Expires') }}</th>
                <th scope="col">{{ __('Status') }}</th>
                <th scope="col">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($clients as $client)
                @php($expired = $client->isExpired())
                @php($lastUsed = $client->tokens->max('last_used_at'))
                <tr>
                    <td class="mono mut">#{{ $client->id }}</td>
                    <td>
                        <b>{{ $client->name }}</b>
                        <div class="mono mut" style="font-size:.75rem;overflow-wrap:anywhere">{{ $client->client_id }}</div>
                    </td>
                    <td>
                        @if($client->user)
                            <a href="{{ route('admin.users.show', $client->user) }}">{{ $client->user->name }}</a>
                            <div class="mut mono" style="font-size:.76rem">{{ $client->user->email }}</div>
                        @else
                            <span class="mut">—</span>
                        @endif
                    </td>
                    <td>
                        @foreach((array) ($client->abilities ?? []) as $ab)
                            <span class="badge">{{ $ab }}</span>
                        @endforeach
                    </td>
                    <td class="mono mut">{{ $lastUsed?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="mono mut">{{ $client->expires_at?->format('Y-m-d') ?? __('never') }}</td>
                    <td><span class="badge {{ $expired ? 'closed' : 'active' }}">{{ $expired ? __('expired') : __('active') }}</span></td>
                    <td style="white-space:nowrap">
                        @unless($expired)
                            <form class="inline" method="POST" action="{{ route('admin.oauth-clients.rotate', $client) }}" data-confirm="{{ __('Rotate this client secret? Existing tokens stop working immediately.') }}">
                                @csrf
                                <button class="btn secondary" type="submit">{{ __('Rotate') }}</button>
                            </form>
                        @endunless
                        <form class="inline" method="POST" action="{{ route('admin.oauth-clients.destroy', $client) }}" data-confirm="{{ __('Revoke this OAuth client immediately?') }}">
                            @csrf @method('DELETE')
                            <button class="btn danger" type="submit">{{ __('Revoke') }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty">{{ __('No OAuth clients found.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $clients->links() }}
@endsection
