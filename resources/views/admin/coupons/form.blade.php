@extends('admin.layout')
@section('title', $coupon->exists ? __('Edit coupon') : __('New coupon'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.coupons.index') }}">{{ __('Coupons') }}</a> / {{ $coupon->exists ? $coupon->code : __('New') }}</div>
        <h1>{{ $coupon->exists ? $coupon->code : __('New coupon') }}</h1>
    </div>
    @if($coupon->exists)
        <div class="actions"><form class="inline" method="POST" action="{{ route('admin.coupons.destroy', $coupon) }}" data-confirm="{{ __('Delete?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form></div>
    @endif
</div>
<div class="card" style="max-width:680px">
<form method="POST" action="{{ $coupon->exists ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}">
    @csrf @if($coupon->exists) @method('PUT') @endif
    <div class="grid3">
        <div><label for="f-code">{{ __('Code') }}</label><input id="f-code" name="code" class="mono" style="text-transform:uppercase" value="{{ old('code', $coupon->code) }}" required></div>
        <div><label for="f-type">{{ __('Type') }}</label><select id="f-type" name="type"><option value="percent" @selected(old('type', $coupon->type) === 'percent')>{{ __('Percent %') }}</option><option value="fixed" @selected(old('type', $coupon->type) === 'fixed')>{{ __('Fixed amount') }}</option></select></div>
        <div><label for="f-value">{{ __('Value') }}</label><input id="f-value" name="value" type="number" step="0.01" value="{{ old('value', $coupon->value) }}" required></div>
    </div>
    <div class="grid2">
        <div><label for="coupon-scope">{{ __('Scope') }}</label><select name="scope" id="coupon-scope"><option value="all" @selected(old('scope', $coupon->scope) === 'all')>{{ __('All products') }}</option><option value="product" @selected(old('scope', $coupon->scope) === 'product')>{{ __('One product') }}</option></select></div>
        <div id="coupon-product-wrap">
            <label for="coupon-product">{{ __('Product') }}</label>
            <select name="product_id" id="coupon-product">
                <option value="">— {{ __('Select') }} —</option>
                @foreach($products as $p)
                    <option value="{{ $p->id }}" @selected((string) old('product_id', $primaryProductId ?? '') === (string) $p->id)>#{{ $p->id }} — {{ $p->name() }}</option>
                @endforeach
            </select>
        </div>
        <div id="coupon-extra-wrap">
            <label for="coupon-extra">{{ __('Extra products') }}</label>
            <select id="coupon-extra" name="extra_product_ids[]" multiple size="5">
                @foreach($products as $p)
                    <option value="{{ $p->id }}" @selected(in_array((string) $p->id, old('extra_product_ids', $extraProductIds ?? []), true))>#{{ $p->id }} — {{ $p->name() }}</option>
                @endforeach
            </select>
        </div>
        <div><label for="f-max-uses">{{ __('Max uses') }}</label><input id="f-max-uses" name="max_uses" type="number" value="{{ old('max_uses', $coupon->max_uses) }}"></div>
        <div><label for="f-max-uses-per-user">{{ __('Max uses per user') }}</label><input id="f-max-uses-per-user" name="max_uses_per_user" type="number" min="1" value="{{ old('max_uses_per_user', $coupon->max_uses_per_user) }}"></div>
        <div><label for="f-min-total">{{ __('Min total') }}</label><input id="f-min-total" name="min_total" type="number" step="0.01" value="{{ old('min_total', $coupon->min_total) }}"></div>
        <div><label for="f-starts-at">{{ __('Starts at') }}</label><input id="f-starts-at" name="starts_at" type="date" value="{{ old('starts_at', $coupon->starts_at?->format('Y-m-d')) }}"></div>
        <div><label for="f-expires-at">{{ __('Expires at') }}</label><input id="f-expires-at" name="expires_at" type="date" value="{{ old('expires_at', $coupon->expires_at?->format('Y-m-d')) }}"></div>
    </div>
    <label><input type="checkbox" name="active" value="1" @checked(old('active', $coupon->active ?? true))> {{ __('Active') }}</label>
    <label><input type="checkbox" name="recurring" value="1" @checked(old('recurring', $coupon->recurring ?? false))> {{ __('Recurring discount on renewals') }}</label>
    <br><button class="btn" type="submit">{{ __('Save coupon') }}</button>
</form>
</div>
<script>
(function () {
    var scope = document.getElementById('coupon-scope');
    var wrap = document.getElementById('coupon-product-wrap');
    var extra = document.getElementById('coupon-extra-wrap');
    if (!scope || !wrap) return;
    function sync() {
        var show = scope.value === 'product';
        wrap.style.display = show ? '' : 'none';
        if (extra) extra.style.display = show ? '' : 'none';
    }
    scope.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
