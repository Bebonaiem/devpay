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
    <thead><tr><th scope="col">{{ __('Code') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Value') }}</th><th scope="col">{{ __('Used') }}</th><th scope="col">{{ __('Expires') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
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
</tbody></table>
</div>
{{ $coupons->links() }}
@endsection
