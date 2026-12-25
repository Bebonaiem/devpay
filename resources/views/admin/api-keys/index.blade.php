@extends('admin.layout')
@section('title', __('API keys'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('API keys') }}</h1>
        <p class="sub">{{ __('Manage Sanctum personal access tokens across all user accounts.') }}</p>
    </div>
</div>

@if(session('api_key_once'))
    @php($created = session('api_key_once'))
    <div class="card" style="border-color:rgba(61,220,132,.5)">
        <h2>{{ __('New API key created (shown once)') }}</h2>
        <p class="mut" style="margin:0 0 8px">{{ $created['name'] }} · {{ $created['owner'] }}</p>
        <code class="mono" style="display:block;padding:12px;word-break:break-all;user-select:all">{{ $created['token'] }}</code>
    </div>
@endif

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Total keys') }}</div><div class="val">{{ $stats['total'] }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Active keys') }}</div><div class="val">{{ $stats['active'] }}</div></div>
    <div class="kpi {{ $stats['expired'] > 0 ? 'warn' : '' }}"><div class="lbl">{{ __('Expired keys') }}</div><div class="val">{{ $stats['expired'] }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Used in 24h') }}</div><div class="val">{{ $stats['used_24h'] }}</div></div>
</div>

<div class="card" style="max-width:740px">
    <h2>{{ __('Create API key') }}</h2>
    <form method="POST" action="{{ route('admin.api-keys.store') }}" data-submit-loading>
        @csrf
        <div class="grid2">
            <div>
                <label for="ak-email">{{ __('Owner email') }}</label>
                <input id="ak-email" type="email" name="email" required value="{{ old('email', auth()->user()->email) }}">
            </div>
            <div>
                <label for="ak-name">{{ __('Token name') }}</label>
                <input id="ak-name" type="text" name="name" required placeholder="Discord bot">
            </div>
        </div>
        <label for="ak-expires">{{ __('Expiration') }}</label>
        <select id="ak-expires" name="expires" style="max-width:240px">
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
        <button class="btn" type="submit">{{ __('Create API key') }}</button>
    </form>
</div>

<div class="card flat">
    <div class="toolbar" style="padding:16px 20px 0">
        <form class="search" method="GET" action="{{ route('admin.api-keys.index') }}">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search key name or owner email…') }}" aria-label="{{ __('Search API keys') }}">
            <button class="btn secondary" type="submit">{{ __('Search') }}</button>
        </form>
        <span class="count">{{ __(':n found', ['n' => $tokens->total()]) }}</span>
    </div>
    <table>
        <thead>
            <tr>
                <th scope="col">#</th>
                <th scope="col">{{ __('Name') }}</th>
                <th scope="col">{{ __('Owner') }}</th>
                <th scope="col">{{ __('Abilities') }}</th>
                <th scope="col">{{ __('Last used') }}</th>
                <th scope="col">{{ __('Expires') }}</th>
                <th scope="col">{{ __('Status') }}</th>
                <th scope="col">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($tokens as $token)
                @php($expired = $token->expires_at && $token->expires_at->isPast())
                <tr>
                    <td class="mono mut">#{{ $token->id }}</td>
                    <td><b>{{ $token->name }}</b></td>
                    <td>
                        @if($token->tokenable)
                            <a href="{{ route('admin.users.show', $token->tokenable) }}">{{ $token->tokenable->name }}</a>
                            <div class="mut mono" style="font-size:.76rem">{{ $token->tokenable->email }}</div>
                        @else
                            <span class="mut">—</span>
                        @endif
                    </td>
                    <td>
                        @foreach((array) ($token->abilities ?? []) as $ab)
                            <span class="badge">{{ $ab }}</span>
                        @endforeach
                    </td>
                    <td class="mono mut">{{ $token->last_used_at?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="mono mut">{{ $token->expires_at?->format('Y-m-d') ?? __('never') }}</td>
                    <td><span class="badge {{ $expired ? 'closed' : 'active' }}">{{ $expired ? __('expired') : __('active') }}</span></td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('admin.api-keys.destroy', $token->id) }}" data-confirm="{{ __('Revoke this API key immediately?') }}">
                            @csrf @method('DELETE')
                            <button class="btn danger" type="submit">{{ __('Revoke') }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty">{{ __('No API keys found.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $tokens->links() }}
@endsection
