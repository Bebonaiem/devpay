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
<div class="card flat">
<table>
    <tr><th>{{ __('Code') }}</th><th>{{ __('Type') }}</th><th>{{ __('Value') }}</th><th>{{ __('Used') }}</th><th>{{ __('Expires') }}</th><th>{{ __('Status') }}</th><th></th></tr>
    @foreach($coupons as $c)
        <tr>
            <td class="mono"><b>{{ $c->code }}</b></td>
            <td>{{ __($c->type) }}@if($c->scope === 'product') <small class="mut">#{{ $c->product_id }}</small>@endif</td>
            <td class="mono">{{ $c->value }}</td>
            <td class="mono">{{ $c->used }}{{ $c->max_uses ? '/'.$c->max_uses : '' }}</td>
            <td class="mono mut">{{ $c->expires_at?->format('Y-m-d') ?? '—' }}</td>
            <td><span class="badge {{ $c->active && $c->isUsable() ? 'active' : 'closed' }}">{{ $c->active ? ($c->isUsable() ? __('live') : __('spent')) : __('off') }}</span></td>
            <td><a href="{{ route('admin.coupons.edit', $c) }}">{{ __('Edit') }}</a></td>
        </tr>
    @endforeach
</table>
</div>
{{ $coupons->links() }}
@endsection
