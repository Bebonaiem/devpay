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
<form method="POST" action="{{ route('admin.services.bulk') }}" id="bulk-form">@csrf
    <div class="toolbar" style="padding:12px 20px">
        <label class="check" style="margin:0"><input type="checkbox" id="bulk-check-all"> {{ __('Select page') }}</label>
        <select name="action" aria-label="{{ __('Bulk action') }}">
            <option value="suspend">{{ __('Suspend') }}</option>
            <option value="unsuspend">{{ __('Unsuspend') }}</option>
        </select>
        <button class="btn secondary" type="submit" data-confirm="{{ __('Apply this action to the selected services?') }}">{{ __('Apply to selected') }}</button>
        <span class="count" id="bulk-count"></span>
    </div>
<table>
    <thead><tr><th scope="col"><input type="checkbox" id="bulk-check-all-head" aria-label="{{ __('Select all on this page') }}"></th><th scope="col">#</th><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Expires') }}</th><th scope="col">{{ __('Panel') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @forelse($services as $s)
        <tr>
            <td><input type="checkbox" name="ids[]" value="{{ $s->id }}" class="bulk-check" aria-label="{{ __('Select service :id', ['id' => $s->id]) }}"></td>
            <td class="mono">#{{ $s->id }}</td>
            <td class="rowlink"><a href="{{ route('admin.users.show', $s->user) }}">{{ $s->user->name }}</a></td>
            <td>{{ $s->product->name() }}<br><small class="mut mono">{{ $s->cycle }}</small></td>
            <td><span class="badge {{ $s->status }}">{{ __($s->status) }}</span></td>
            <td class="mono mut">{{ $s->expires_at?->format('Y-m-d') ?? '—' }}</td>
            <td class="mono">{{ $s->ptero_server_id ?? '—' }}</td>
            <td><a href="{{ route('admin.services.show', $s) }}">{{ __('Manage') }}</a></td>
        </tr>
    @empty
        <tr><td colspan="8"><div class="empty">@include('admin.partials.icon', ['name' => 'server']){{ __('No services match.') }}</div></td></tr>
    @endforelse
</tbody></table>
</form>
</div>
{{ $services->links() }}
<script>
(function () {
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.bulk-check'));
    var alls = [document.getElementById('bulk-check-all'), document.getElementById('bulk-check-all-head')].filter(Boolean);
    var count = document.getElementById('bulk-count');
    var selectedLabel = @js(__('selected'));
    function sync() {
        var checked = boxes.filter(function (b) { return b.checked; }).length;
        if (count) count.textContent = checked ? (checked + ' ' + selectedLabel) : '';
        alls.forEach(function (all) { all.checked = boxes.length > 0 && checked === boxes.length; });
    }
    alls.forEach(function (all) {
        all.addEventListener('change', function () {
            var state = all.checked;
            boxes.forEach(function (b) { b.checked = state; });
            sync();
        });
    });
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    sync();
})();
</script>
@endsection
