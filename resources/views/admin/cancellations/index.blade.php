@extends('admin.layout')
@section('title', __('Cancellations'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Manage') }}</div>
        <h1>{{ __('Cancellations') }}</h1>
        <p class="sub">{{ __('Approve to terminate immediately, reject to keep the service running.') }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('Service') }}</th><th scope="col">{{ __('Reason') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @forelse($requests as $req)
        <tr>
            <td class="mono">#{{ $req->id }}</td>
            <td>{{ $req->user->name }}</td>
            <td class="rowlink"><a href="{{ route('admin.services.show', $req->service) }}">#{{ $req->service_id }} {{ $req->service->product->name() }}</a></td>
            <td>{{ \App\Models\CancellationRequest::reasonLabel((string) $req->reason) }}@if($req->note)<br><small class="mut">{{ \Illuminate\Support\Str::limit($req->note, 80) }}</small>@endif</td>
            <td><span class="badge {{ $req->status === 'approved' ? 'closed' : ($req->status === 'rejected' ? 'answered' : 'pending') }}">{{ __($req->status) }}</span></td>
            <td>
                @if($req->status === 'pending')
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        @role('admin|support')<form class="inline" method="POST" action="{{ route('admin.cancellations.approve', $req) }}" data-confirm="{{ __('Terminate the service now?') }}">@csrf<button class="btn danger" type="submit">{{ __('Approve') }}</button></form>@endrole
                        @role('admin|support')<form class="inline" method="POST" action="{{ route('admin.cancellations.reject', $req) }}">@csrf<button class="btn secondary" type="submit">{{ __('Reject') }}</button></form>@endrole
                    </div>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6"><div class="empty">@include('admin.partials.icon', ['name' => 'inbox']){{ __('No cancellation requests.') }}</div></td></tr>
    @endforelse
</tbody></table>
</div>
{{ $requests->links() }}
@endsection
