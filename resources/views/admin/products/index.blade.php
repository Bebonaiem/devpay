@extends('admin.layout')
@section('title', __('Products'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Catalog') }}</div>
        <h1>{{ __('Products') }}</h1>
        <p class="sub">{{ $products->total() === 1 ? __('1 plan in the storefront.') : __(':n plans in the storefront.', ['n' => $products->total()]) }}</p>
    </div>
    @role('admin')<div class="actions"><a class="btn" href="{{ route('admin.products.create') }}">+ {{ __('New product') }}</a></div>@endrole
</div>
<div class="card flat">
<form method="POST" action="{{ route('admin.products.bulk') }}" id="bulk-form">@csrf
    <div class="toolbar" style="padding:12px 20px">
        <label class="check" style="margin:0"><input type="checkbox" id="bulk-check-all"> {{ __('Select page') }}</label>
        <select name="action" aria-label="{{ __('Bulk action') }}">
            <option value="activate">{{ __('Activate') }}</option>
            <option value="deactivate">{{ __('Deactivate') }}</option>
        </select>
        <button class="btn secondary" type="submit" data-confirm="{{ __('Apply this action to the selected products?') }}">{{ __('Apply to selected') }}</button>
        <span class="count" id="bulk-count"></span>
    </div>
<table>
    <thead><tr><th scope="col"><input type="checkbox" id="bulk-check-all-head" aria-label="{{ __('Select all on this page') }}"></th><th scope="col">{{ __('Image') }}</th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Server') }}</th><th scope="col">{{ __('Cycles') }}</th><th scope="col">{{ __('Stock') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($products as $p)
        <tr>
            <td><input type="checkbox" name="ids[]" value="{{ $p->id }}" class="bulk-check" aria-label="{{ __('Select product :id', ['id' => $p->id]) }}"></td>
            <td>@if($p->image)<img src="{{ $p->imageUrl() }}" alt="" style="width:72px;height:40px;object-fit:cover;border-radius:6px">@endif</td>
            <td class="rowlink"><a href="{{ route('admin.products.edit', $p) }}">{{ $p->name() }}</a><br><small class="mut mono">{{ $p->slug }}</small></td>
            <td><span class="badge">{{ $p->server_type }}</span></td>
            <td>@foreach($p->prices as $price)<span class="badge">{{ $price->cycle }} · {{ $price->price }}</span> @endforeach</td>
            <td>@if($p->stock === null)<span class="mut">{{ __('Unlimited') }}</span>@elseif((int) $p->stock === 0)<span class="badge closed">{{ __('Out of stock') }}</span>@else<span class="mono">{{ $p->stock }}</span>@endif</td>
            <td><span class="badge {{ $p->active ? 'active' : 'closed' }}">{{ $p->active ? __('live') : __('hidden') }}</span></td>
            <td><a href="{{ route('admin.products.edit', $p) }}">{{ __('Edit') }}</a> @role('admin')<button class="btn secondary sm" type="submit" form="dup-{{ $p->id }}">{{ __('Duplicate') }}</button>@endrole</td>
        </tr>
    @endforeach
</tbody></table>
</form>
@role('admin')
    @foreach($products as $p)
        <form id="dup-{{ $p->id }}" method="POST" action="{{ route('admin.products.duplicate', $p) }}" data-submit-loading hidden>@csrf</form>
    @endforeach
@endrole
</div>
{{ $products->links() }}
<script>
(function () {
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.bulk-check'));
    var all = document.getElementById('bulk-check-all-head');
    var count = document.getElementById('bulk-count');
    function sync() {
        var checked = boxes.filter(function (b) { return b.checked; }).length;
        if (count) count.textContent = checked ? (checked + ' {{ __('selected') }}') : '';
        if (all) all.checked = boxes.length > 0 && checked === boxes.length;
    }
    if (all) all.addEventListener('change', function () {
        boxes.forEach(function (b) { b.checked = all.checked; });
        sync();
    });
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    sync();
})();
</script>
@endsection
