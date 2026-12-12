@extends('admin.layout')
@section('title', __('Order').' #'.$order->id)
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.orders.index') }}">{{ __('Orders') }}</a> / #{{ $order->id }}</div>
        <h1>{{ __('Order') }} <span class="mono">#{{ $order->id }}</span> <span class="badge {{ $order->status }}">{{ __($order->status) }}</span></h1>
        <p class="sub">{{ __('Placed :date by :name', ['date' => $order->created_at->format('Y-m-d H:i'), 'name' => $order->user->name]) }}</p>
    </div>
</div>
<dl class="def">
    <div><dt>{{ __('Subtotal') }}</dt><dd class="mono">{{ $order->subtotal }} {{ $order->currency }}</dd></div>
    <div><dt>{{ __('Setup fee') }}</dt><dd class="mono">{{ $order->setup_fee }} {{ $order->currency }}</dd></div>
    <div><dt>{{ __('Discount') }}</dt><dd class="mono">−{{ $order->discount }} {{ $order->currency }}</dd></div>
    <div><dt>{{ __('Tax') }}</dt><dd class="mono">{{ $order->tax }} {{ $order->currency }}</dd></div>
    <div><dt>{{ __('Total') }}</dt><dd class="mono">{{ $order->total }} {{ $order->currency }}</dd></div>
</dl>
<div class="card flat">
    <h2>{{ __('Items') }}</h2>
    <table>
        <thead><tr><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Cycle') }}</th><th scope="col">{{ __('Price') }}</th></tr></thead><tbody>
        @foreach($order->items as $item)<tr><td>{{ $item->product->name() }}</td><td><span class="badge">{{ $item->cycle }}</span></td><td class="mono">{{ $item->price }} {{ $order->currency }}</td></tr>@endforeach
    </tbody></table>
</div>
<div class="card flat">
    <h2>{{ __('Invoices') }}</h2>
    <table>
        <thead><tr><th scope="col">#</th><th scope="col">{{ __('Total') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
        @foreach($order->invoices as $inv)<tr><td class="mono">#{{ $inv->id }}</td><td class="mono">{{ $inv->total }} {{ $inv->currency }}</td><td><span class="badge {{ $inv->status }}">{{ __($inv->status) }}</span></td><td><a href="{{ route('admin.invoices.show', $inv) }}">{{ __('View') }}</a></td></tr>@endforeach
    </tbody></table>
</div>
@endsection
