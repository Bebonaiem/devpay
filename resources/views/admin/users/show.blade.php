@extends('admin.layout')
@section('title', $user->name)
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.users.index') }}">{{ __('Clients') }}</a> / {{ $user->name }}</div>
        <h1>{{ $user->name }}</h1>
        <p class="sub">{{ $user->email }} · {{ __('joined :date', ['date' => $user->created_at->format('Y-m-d')]) }}</p>
    </div>
    <div class="actions">
        @foreach($user->roles as $r)<span class="badge">{{ $r->name }}</span>@endforeach
    </div>
</div>
<dl class="def">
    <div><dt>{{ __('Wallet balance') }}</dt><dd class="mono">{{ $user->balance }} {{ \App\Models\Currency::baseCode() }}</dd></div>
    <div><dt>{{ __('Country') }}</dt><dd class="mono">{{ $user->country ?? '—' }}</dd></div>
    <div><dt>{{ __('Language') }}</dt><dd class="mono">{{ $user->lang }}</dd></div>
    <div><dt>{{ __('Referral code') }}</dt><dd class="mono">{{ $user->referral_code ?? '—' }}</dd></div>
    <div><dt>{{ __('Panel user') }}</dt><dd class="mono">{{ $user->ptero_user_id ?? '—' }}</dd></div>
</dl>
<div class="grid2">
    <div class="card">
        <h3>{{ __('Adjust balance') }} <small class="mut">({{ \App\Models\Currency::baseCode() }})</small></h3>
        <form class="inline" method="POST" action="{{ route('admin.users.balance', $user) }}">@csrf
            <div style="display:flex;gap:8px">
                <input name="amount" type="number" step="0.01" placeholder="+50 / −20" style="margin:0" aria-label="{{ __('Amount in :code', ['code' => \App\Models\Currency::baseCode()]) }}">
                <button class="btn">{{ __('Apply') }}</button>
            </div>
        </form>
    </div>
    <div class="card">
        <h3>{{ __('Role') }}</h3>
        <form class="inline" method="POST" action="{{ route('admin.users.role', $user) }}">@csrf
            <div style="display:flex;gap:8px">
                <select name="role" style="margin:0">
                    @foreach(['client', 'support', 'accountant', 'admin'] as $r)<option @selected($user->hasRole($r))>{{ $r }}</option>@endforeach
                </select>
                <button class="btn secondary">{{ __('Set') }}</button>
            </div>
        </form>
    </div>
</div>
<div class="grid2">
    <div class="card flat">
        <h3>{{ __('Services') }}</h3>
        <table>
            <tr><th>#</th><th>{{ __('Product') }}</th><th>{{ __('Status') }}</th><th>{{ __('Expires') }}</th></tr>
            @foreach($user->services as $s)<tr><td class="mono">#{{ $s->id }}</td><td>{{ $s->product->name() }}</td><td><span class="badge {{ $s->status }}">{{ __($s->status) }}</span></td><td class="mono mut">{{ $s->expires_at?->format('Y-m-d') ?? '—' }}</td></tr>@endforeach
        </table>
    </div>
    <div class="card flat">
        <h3>{{ __('Invoices') }}</h3>
        <table>
            <tr><th>#</th><th>{{ __('Total') }}</th><th>{{ __('Status') }}</th></tr>
            @foreach($user->invoices as $inv)<tr><td class="mono">#{{ $inv->id }}</td><td class="mono">{{ $inv->total }} {{ $inv->currency }}</td><td><span class="badge {{ $inv->status }}">{{ __($inv->status) }}</span></td></tr>@endforeach
        </table>
    </div>
</div>
@endsection
