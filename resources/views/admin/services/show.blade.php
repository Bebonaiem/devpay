@extends('admin.layout')
@section('title', __('Service').' #'.$service->id)
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.services.index') }}">{{ __('Services') }}</a> / #{{ $service->id }}</div>
        <h1>{{ $service->product->name() }} <span class="badge {{ $service->status }}">{{ __($service->status) }}</span></h1>
        <p class="sub">{{ $service->user->name }} · {{ $service->cycle }} · {{ __('Expires') }} {{ $service->expires_at?->format('Y-m-d H:i') ?? '—' }}</p>
    </div>
</div>
<dl class="def">
    <div><dt>{{ __('Client') }}</dt><dd><a href="{{ route('admin.users.show', $service->user) }}">{{ $service->user->name }}</a></dd></div>
    <div><dt>{{ __('Panel server') }}</dt><dd class="mono">{{ $service->ptero_server_id ?? __('not linked') }}</dd></div>
    <div><dt>{{ __('Panel user') }}</dt><dd class="mono">{{ $service->ptero_user_id ?? '—' }}</dd></div>
    <div><dt>{{ __('Suspended') }}</dt><dd class="mono">{{ $service->suspended_at?->format('Y-m-d H:i') ?? '—' }}</dd></div>
    <div><dt>{{ __('Terminated') }}</dt><dd class="mono">{{ $service->terminated_at?->format('Y-m-d H:i') ?? '—' }}</dd></div>
    @if(! empty($service->properties['panel']))
        <div><dt>{{ __('Panel state') }}</dt><dd><span class="badge {{ ($service->properties['panel']['suspended'] ?? false) ? 'suspended' : 'active' }}">{{ ($service->properties['panel']['suspended'] ?? false) ? __('suspended on panel') : __('live on panel') }}</span> <small class="mut mono">{{ $service->properties['panel']['synced_at'] ?? '' }}</small></dd></div>
    @endif
</dl>
<div class="actionbar">
    <form class="inline" method="POST" action="{{ route('admin.services.unsuspend', $service) }}">@csrf<button class="btn ok" type="submit">{{ __('Unsuspend') }}</button></form>
    <form class="inline" method="POST" action="{{ route('admin.services.suspend', $service) }}">@csrf<button class="btn danger" type="submit">{{ __('Suspend') }}</button></form>
    @role('admin')<form class="inline" method="POST" action="{{ route('admin.services.retry', $service) }}">@csrf<button class="btn secondary" type="submit">{{ __('Retry provisioning') }}</button></form>@endrole
    <form class="inline" method="POST" action="{{ route('admin.services.sync', $service) }}">@csrf<button class="btn secondary" type="submit">{{ __('Sync from panel') }}</button></form>
    @role('admin')<form class="inline" method="POST" action="{{ route('admin.services.extend', $service) }}" data-submit-loading>@csrf<input type="number" name="days" value="30" min="1" max="3650" required style="width:84px;margin:0" aria-label="{{ __('Days') }}"><button class="btn secondary" type="submit">{{ __('Extend service') }}</button></form>@endrole
    @role('admin')<form class="inline" method="POST" action="{{ route('admin.services.terminate', $service) }}" data-confirm="{{ __('Terminate and delete the panel server?') }}">@csrf<button class="btn danger" type="submit">{{ __('Terminate') }}</button></form>@endrole
</div>
<div class="card flat">
    <h2>{{ __('Renewal invoices') }}</h2>
    <table>
        <thead><tr><th scope="col">#</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Total') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
        @forelse($service->invoices as $invoice)
            <tr><td class="mono">#{{ $invoice->id }}</td><td>{{ __($invoice->type) }}</td><td class="mono">{{ $invoice->total }} {{ $invoice->currency }}</td><td><span class="badge {{ $invoice->status }}">{{ __($invoice->status) }}</span></td><td><a href="{{ route('admin.invoices.show', $invoice) }}">{{ __('Open') }}</a></td></tr>
        @empty
            <tr><td colspan="5"><div class="empty">@include('admin.partials.icon', ['name' => 'receipt']){{ __('No invoices yet.') }}</div></td></tr>
        @endforelse
    </tbody></table>
</div>
@endsection
