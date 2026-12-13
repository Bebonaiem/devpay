@extends('admin.layout')
@section('title', __('Webhook endpoints'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Webhook endpoints') }}</h1>
        <p class="sub">{{ __('Outgoing webhook endpoints owned by clients. Pausing an endpoint stops its deliveries immediately.') }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Endpoint') }}</th><th scope="col">{{ __('Owner') }}</th><th scope="col">{{ __('Events') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Deliveries') }}</th><th scope="col">{{ __('Last delivery') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @forelse($endpoints as $ep)
        <tr>
            <td class="mono mut">#{{ $ep->id }}</td>
            <td>{{ $ep->name }}<br><small class="mut mono">{{ $ep->url }}</small></td>
            <td>{{ $ep->user?->name ?? '—' }}<br><small class="mut mono">{{ $ep->user?->email ?? '' }}</small></td>
            <td class="mono" style="font-size:.78rem">{{ implode(', ', $ep->events ?? []) }}</td>
            <td>
                <span class="badge {{ $ep->active ? 'active' : 'closed' }}">{{ $ep->active ? __('Active') : __('Paused') }}</span>
                @if($ep->last_status)<br><small class="mut mono">{{ $ep->last_status }}</small>@endif
            </td>
            <td class="mono">{{ $ep->deliveries_count }}</td>
            <td class="mono mut">{{ $ep->last_delivered_at?->format('Y-m-d H:i') ?? '—' }}</td>
            <td>
                <form class="inline" method="POST" action="{{ route('admin.webhooks.toggle', $ep) }}" data-submit-loading>@csrf
                    <button class="btn secondary sm" type="submit">{{ $ep->active ? __('Pause') : __('Resume') }}</button>
                </form>
                <form class="inline" method="POST" action="{{ route('admin.webhooks.destroy', $ep) }}" data-confirm="{{ __('Delete this endpoint?') }}" data-submit-loading>@csrf @method('DELETE')
                    <button class="btn danger sm" type="submit">{{ __('Delete') }}</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="mut">{{ __('No webhook endpoints yet.') }}</td></tr>
    @endforelse
</tbody></table>
</div>
{{ $endpoints->links() }}
@endsection
