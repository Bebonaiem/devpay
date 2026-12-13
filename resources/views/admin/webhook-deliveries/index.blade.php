@extends('admin.layout')
@section('title', __('Webhook deliveries'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Webhook deliveries') }}</h1>
        <p class="sub">{{ __('Every outgoing webhook attempt, newest first.') }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Endpoint') }}</th><th scope="col">{{ __('Event') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Error') }}</th><th scope="col">{{ __('Time') }}</th></tr></thead><tbody>
    @forelse($deliveries as $d)
        <tr>
            <td class="mono mut">#{{ $d->id }}</td>
            <td>{{ $d->endpoint?->name ?? '—' }}<br><small class="mut mono">{{ $d->endpoint?->url ?? '' }}</small><br><small class="mut mono">{{ $d->endpoint?->user?->email ?? '' }}</small></td>
            <td class="mono">{{ $d->event }}</td>
            <td><span class="badge {{ $d->success ? 'active' : 'closed' }}">{{ $d->status_code ?? ($d->success ? 'ok' : 'failed') }}</span></td>
            <td class="mut" style="max-width:360px">{{ $d->error ?? '—' }}</td>
            <td class="mono mut">{{ $d->created_at->format('Y-m-d H:i') }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="mut">{{ __('No webhook deliveries yet.') }}</td></tr>
    @endforelse
</tbody></table>
</div>
{{ $deliveries->links() }}
@endsection
