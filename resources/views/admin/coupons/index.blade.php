@extends('admin.layout')
@section('title', __('Coupons'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Marketing') }}</div>
        <h1>{{ __('Coupons') }}</h1>
        <p class="sub">{{ __(':n discount codes driving sales.', ['n' => $coupons->total()]) }}</p>
    </div>
    <div class="actions"><a class="btn" href="{{ route('admin.coupons.create') }}">+ {{ __('New coupon') }}</a></div>
</div>
@if(session('generated_coupons'))
    <div class="notice info" role="status" style="margin-bottom:18px">
        <div>
            <strong>{{ __('Generated codes (shown once):') }}</strong>
            <pre class="code-block" dir="ltr" style="margin-top:8px;white-space:pre-wrap">{{ implode("\n", session('generated_coupons')) }}</pre>
        </div>
    </div>
@endif
<div class="card">
    <h2>{{ __('Generate codes') }}</h2>
    <form method="POST" action="{{ route('admin.coupons.generate') }}" data-submit-loading>@csrf
        <div class="grid2">
            <div>
                <label for="gen-prefix">{{ __('Prefix') }}</label><input id="gen-prefix" name="prefix" class="mono" style="text-transform:uppercase" maxlength="16" placeholder="SALE">
                <label for="gen-count">{{ __('Count') }}</label><input id="gen-count" name="count" type="number" min="1" max="100" value="10" required>
            </div>
            <div>
                <label for="gen-type">{{ __('Type') }}</label><select id="gen-type" name="type"><option value="percent">{{ __('Percent') }}</option><option value="fixed">{{ __('Fixed') }}</option></select>
                <label for="gen-value">{{ __('Value') }}</label><input id="gen-value" name="value" type="number" step="0.01" min="0.01" required>
            </div>
        </div>
        <label for="gen-max-uses">{{ __('Max uses') }}</label><input id="gen-max-uses" name="max_uses" type="number" min="1">
        <label for="gen-max-uses-per-user">{{ __('Max uses per user') }}</label><input id="gen-max-uses-per-user" name="max_uses_per_user" type="number" min="1">
        <label for="gen-min-total">{{ __('Min total') }}</label><input id="gen-min-total" name="min_total" type="number" step="0.01" min="0">
        <label for="gen-starts-at">{{ __('Starts at') }}</label><input id="gen-starts-at" name="starts_at" type="date">
        <label for="gen-expires">{{ __('Expires at') }}</label><input id="gen-expires" name="expires_at" type="date">
        <label><input type="checkbox" name="recurring" value="1"> {{ __('Recurring discount on renewals') }}</label>
        <button class="btn" type="submit">{{ __('Generate codes') }}</button>
    </form>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">{{ __('Code') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Value') }}</th><th scope="col">{{ __('Used') }}</th><th scope="col">{{ __('Expires') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($coupons as $c)
        <tr>
            <td class="mono"><b>{{ $c->code }}</b></td>
            <td>{{ __($c->type) }}@if($c->scope === 'product' && $c->products->isNotEmpty()) <small class="mut">#{{ $c->products->pluck('id')->implode(', #') }}</small>@endif</td>
            <td class="mono">{{ $c->value }}</td>
            <td class="mono">{{ $c->used }}{{ $c->max_uses ? '/'.$c->max_uses : '' }}</td>
            <td class="mono mut">{{ $c->expires_at?->format('Y-m-d') ?? '—' }}</td>
            <td><span class="badge {{ $c->active && $c->isUsable() ? 'active' : 'closed' }}">{{ $c->active ? ($c->isUsable() ? __('live') : __('spent')) : __('off') }}</span></td>
            <td><a href="{{ route('admin.coupons.edit', $c) }}">{{ __('Edit') }}</a></td>
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $coupons->links() }}
@endsection
