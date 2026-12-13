@extends('admin.layout')
@section('title', __('Services'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Manage') }}</div>
        <h1>{{ __('Services') }}</h1>
        <p class="sub">{{ __(':n provisioned services across all panels.', ['n' => $services->total()]) }}</p>
    </div>
</div>
<div class="card flat">
    <div class="toolbar" style="padding:16px 20px 0">
        <form class="search" method="GET" action="{{ route('admin.services.index') }}">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search id, email, status, panel id…') }}" aria-label="{{ __('Search services') }}">
            <button class="btn secondary" type="submit">{{ __('Search') }}</button>
        </form>
        <span class="count">{{ __(':n found', ['n' => $services->total()]) }}</span>
    </div>
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Expires') }}</th><th scope="col">{{ __('Panel') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @forelse($services as $s)
        <tr>
            <td class="mono">#{{ $s->id }}</td>
            <td class="rowlink"><a href="{{ route('admin.users.show', $s->user) }}">{{ $s->user->name }}</a></td>
            <td>{{ $s->product->name() }}<br><small class="mut mono">{{ $s->cycle }}</small></td>
            <td><span class="badge {{ $s->status }}">{{ __($s->status) }}</span></td>
            <td class="mono mut">{{ $s->expires_at?->format('Y-m-d') ?? '—' }}</td>
            <td class="mono">{{ $s->ptero_server_id ?? '—' }}</td>
            <td><a href="{{ route('admin.services.show', $s) }}">{{ __('Manage') }}</a></td>
        </tr>
    @empty
        <tr><td colspan="7"><div class="empty">@include('admin.partials.icon', ['name' => 'server']){{ __('No services match.') }}</div></td></tr>
    @endforelse
</tbody></table>
</div>
{{ $services->links() }}
@endsection
