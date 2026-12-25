@extends('admin.layout')
@section('title', __('Invoices'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Billing') }}</div>
        <h1>{{ __('Invoices') }}</h1>
        <p class="sub">{{ __(':n invoices · chase the amber and red ones first.', ['n' => $invoices->total()]) }}</p>
    </div>
</div>
<div class="card flat">
    <div class="toolbar" style="padding:16px 20px 0">
        <form class="search" method="GET" action="{{ route('admin.invoices.index') }}">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search number, id, email, status…') }}" aria-label="{{ __('Search invoices') }}">
            <button class="btn secondary" type="submit">{{ __('Search') }}</button>
        </form>
        <span class="count">{{ __(':n found', ['n' => $invoices->total()]) }}</span>
        <a class="btn secondary" style="padding:6px 12px;font-size:.8rem" href="{{ route('admin.invoices.index') }}">{{ __('All invoices') }}</a>
        <a class="btn secondary" style="padding:6px 12px;font-size:.8rem" href="{{ route('admin.invoices.index', ['gateway' => 'manual', 'status' => 'pending']) }}">{{ __('Manual pending') }}</a>
        <a class="btn secondary" style="padding:6px 12px;font-size:.8rem" href="{{ route('admin.invoices.index', ['claimed' => 1]) }}">{{ __('Claimed') }}</a>
    </div>
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Total') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Due') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @forelse($invoices as $inv)
        <tr>
            <td class="mono">{{ $inv->displayNumber() }}</td>
            <td class="rowlink"><a href="{{ route('admin.users.show', $inv->user) }}">{{ $inv->user->name }}</a><br><small class="mut">{{ $inv->user->email }}</small></td>
            <td><span class="badge">{{ __($inv->type) }}</span></td>
            <td class="mono"><b>{{ $inv->total }}</b> {{ $inv->currency }}</td>
            <td><span class="badge {{ $inv->status }}">{{ __($inv->status) }}</span>@if(! empty($inv->meta['manual_claim']['claimed_at'] ?? null)) <span class="badge pending">{{ __('Claimed') }}</span>@endif</td>
            <td class="mono mut">{{ $inv->due_date?->format('Y-m-d') ?? '—' }}</td>
            <td><a href="{{ route('admin.invoices.show', $inv) }}">{{ __('View') }}</a></td>
        </tr>
    @empty
        <tr><td colspan="7"><div class="empty">@include('admin.partials.icon', ['name' => 'receipt']){{ __('No invoices match.') }}</div></td></tr>
    @endforelse
</tbody></table>
</div>
{{ $invoices->links() }}
@endsection
