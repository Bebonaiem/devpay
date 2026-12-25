@extends('admin.layout')
@section('title', __('Clients'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Manage') }}</div>
        <h1>{{ __('Clients') }}</h1>
        <p class="sub">{{ __(':n registered accounts.', ['n' => $users->total()]) }}</p>
    </div>
</div>
<div class="card flat">
    <div class="toolbar" style="padding:16px 20px 0">
        <form class="search" method="GET" action="{{ route('admin.users.index') }}">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search name or email…') }}" aria-label="{{ __('Search clients') }}">
            <button class="btn secondary" type="submit">{{ __('Search') }}</button>
        </form>
        <span class="count">{{ __(':n found', ['n' => $users->total()]) }}</span>
    </div>
<table>
    <thead><tr><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('Balance') }}</th><th scope="col">{{ __('Roles') }}</th><th scope="col">{{ __('Joined') }}</th><th scope="col">{{ __('Last login') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @forelse($users as $u)
        <tr>
            <td class="rowlink"><a href="{{ route('admin.users.show', $u) }}">{{ $u->name }}</a><br><small class="mut">{{ $u->email }}</small></td>
            <td class="mono">{{ collect(app(\App\Services\WalletService::class)->balances($u))->map(fn ($amt, $code) => rtrim(rtrim(number_format($amt, 2), '0'), '.').' '.$code)->implode(' · ') }}</td>
            <td>@foreach($u->roles as $r)<span class="badge">{{ $r->name }}</span> @endforeach</td>
            <td class="mono mut">{{ $u->created_at->format('Y-m-d') }}</td>
            <td class="mono mut">@if($u->lastLogin){{ $u->lastLogin->created_at->format('Y-m-d') }} <small>{{ $u->lastLogin->ip }}</small>@else — @endif</td>
            <td><a href="{{ route('admin.users.show', $u) }}">{{ __('Open') }}</a></td>
        </tr>
    @empty
        <tr><td colspan="6"><div class="empty">@include('admin.partials.icon', ['name' => 'users']){{ __('No clients match.') }}</div></td></tr>
    @endforelse
</tbody></table>
</div>
{{ $users->links() }}
@endsection
