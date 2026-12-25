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
    <div><dt>{{ __('Wallet balance') }}</dt><dd class="mono">{{ collect(app(\App\Services\WalletService::class)->balances($user))->map(fn ($amt, $code) => rtrim(rtrim(number_format($amt, 2), '0'), '.').' '.$code)->implode(' · ') }}</dd></div>
    <div><dt>{{ __('Country') }}</dt><dd class="mono">{{ $user->country ?? '—' }}</dd></div>
    <div><dt>{{ __('Language') }}</dt><dd class="mono">{{ $user->lang }}</dd></div>
    <div><dt>{{ __('Referral code') }}</dt><dd class="mono">{{ $user->referral_code ?? '—' }}</dd></div>
    <div><dt>{{ __('Panel user') }}</dt><dd class="mono">{{ $user->ptero_user_id ?? '—' }}</dd></div>
    <div><dt>{{ __('Last login') }}</dt><dd class="mono">{{ $user->lastLogin?->created_at->format('Y-m-d H:i') ?? '—' }} @if($user->lastLogin)<small class="mut">{{ $user->lastLogin->ip }}</small>@endif</dd></div>
</dl>
@role('admin')
<div class="grid2">
    <div class="card">
        <h2>{{ __('Adjust balance') }}</h2>
        <form class="inline" method="POST" action="{{ route('admin.users.balance', $user) }}">@csrf
            <div style="display:flex;gap:8px">
                <input name="amount" type="number" step="0.01" placeholder="+50 / −20" style="margin:0" aria-label="{{ __('Amount') }}">
                <select name="currency" style="margin:0" aria-label="{{ __('Currency') }}">
                    @foreach(\App\Models\Currency::cachedActive() as $cur)<option value="{{ $cur->code }}" @selected($cur->code === \App\Models\Currency::baseCode())>{{ $cur->code }}</option>@endforeach
                </select>
                <button class="btn" type="submit">{{ __('Apply') }}</button>
            </div>
        </form>
    </div>
    <div class="card">
        <h2>{{ __('Role') }}</h2>
        <form class="inline" method="POST" action="{{ route('admin.users.role', $user) }}">@csrf
            <div style="display:flex;gap:8px">
                <select name="role" style="margin:0" aria-label="{{ __('Role') }}">
                    @foreach(['client', 'support', 'accountant', 'admin'] as $r)<option @selected($user->hasRole($r))>{{ $r }}</option>@endforeach
                </select>
                <button class="btn secondary" type="submit">{{ __('Set') }}</button>
            </div>
        </form>
    </div>
</div>
<div class="card">
        <h2>{{ __('Account recovery') }}</h2>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @unless($user->email_verified_at)
                <form class="inline" method="POST" action="{{ route('admin.users.resend-verification', $user) }}" data-submit-loading>@csrf<button class="btn secondary" type="submit">{{ __('Resend verification email') }}</button></form>
            @endunless
            <form class="inline" method="POST" action="{{ route('admin.users.password-reset', $user) }}" data-submit-loading>@csrf<button class="btn secondary" type="submit">{{ __('Send password reset email') }}</button></form>
            @if($user->hasTwoFactor())
                <form class="inline" method="POST" action="{{ route('admin.users.disable-2fa', $user) }}" data-confirm="{{ __('Disable two-factor authentication for this user? They will sign in with password only.') }}" data-submit-loading>@csrf<button class="btn danger sm" type="submit">{{ __('Disable two-factor authentication') }}</button></form>
            @endif
        </div>
        <form class="inline" method="POST" action="{{ route('admin.users.email', $user) }}" data-submit-loading style="margin-top:12px">@csrf
            <div style="display:flex;gap:8px">
                <input name="email" type="email" required placeholder="{{ __('New email') }}" style="margin:0" aria-label="{{ __('New email') }}">
                <button class="btn secondary" type="submit">{{ __('Change email') }}</button>
            </div>
        </form>
        <form class="inline" method="POST" action="{{ route('admin.users.name', $user) }}" data-submit-loading style="margin-top:12px">@csrf
            <div style="display:flex;gap:8px">
                <input name="first_name" type="text" required maxlength="100" value="{{ $user->first_name }}" placeholder="{{ __('First name') }}" style="margin:0" aria-label="{{ __('First name') }}">
                <input name="last_name" type="text" maxlength="100" value="{{ $user->last_name }}" placeholder="{{ __('Last name') }}" style="margin:0" aria-label="{{ __('Last name') }}">
                <button class="btn secondary" type="submit">{{ __('Save name') }}</button>
            </div>
        </form>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:14px;border-top:1px solid var(--line);align-items:center">
            @if($user->isBanned())
                <span class="badge closed">{{ __('Banned') }}: {{ $user->ban_reason ?: __('No reason specified') }}</span>
                <form class="inline" method="POST" action="{{ route('admin.users.unban', $user) }}">@csrf<button class="btn ok" type="submit">{{ __('Unban account') }}</button></form>
            @elseif($user->id !== auth()->id())
                <form class="inline" method="POST" action="{{ route('admin.users.ban', $user) }}" data-confirm="{{ __('Ban this account and terminate all active sessions?') }}" style="display:flex;gap:8px;flex:1;min-width:260px">@csrf
                    <input name="reason" type="text" maxlength="500" placeholder="{{ __('Suspension reason (optional)') }}" style="margin:0" aria-label="{{ __('Suspension reason') }}">
                    <button class="btn danger" type="submit">{{ __('Ban account') }}</button>
                </form>
            @endif
            <form class="inline" method="POST" action="{{ route('admin.users.sessions.destroy', $user) }}" data-confirm="{{ __('Terminate all active sessions for this user?') }}">@csrf @method('DELETE')<button class="btn secondary" type="submit">{{ __('Revoke all sessions') }}</button></form>
        </div>
    </div>
@endrole
<div class="grid2">
    <div class="card flat">
        <h2>{{ __('Services') }}</h2>
        <table>
            <thead><tr><th scope="col">#</th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Expires') }}</th></tr></thead><tbody>
            @foreach($user->services as $s)<tr><td class="mono">#{{ $s->id }}</td><td>{{ $s->product->name() }}</td><td><span class="badge {{ $s->status }}">{{ __($s->status) }}</span></td><td class="mono mut">{{ $s->expires_at?->format('Y-m-d') ?? '—' }}</td></tr>@endforeach
        </tbody></table>
    </div>
    <div class="card flat">
        <h2>{{ __('Invoices') }}</h2>
        <table>
            <thead><tr><th scope="col">#</th><th scope="col">{{ __('Total') }}</th><th scope="col">{{ __('Status') }}</th></tr></thead><tbody>
            @foreach($user->invoices as $inv)<tr><td class="mono">#{{ $inv->id }}</td><td class="mono">{{ $inv->total }} {{ $inv->currency }}</td><td><span class="badge {{ $inv->status }}">{{ __($inv->status) }}</span></td></tr>@endforeach
        </tbody></table>
    </div>
</div>
@endsection
