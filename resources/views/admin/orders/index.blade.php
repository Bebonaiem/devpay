@extends('admin.layout')
@section('title', __('Orders'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Manage') }}</div>
        <h1>{{ __('Orders') }}</h1>
        <p class="sub">{{ __(':n orders placed through the store.', ['n' => $orders->total()]) }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">#</th><th scope="col">{{ __('Client') }}</th><th scope="col">{{ __('Items') }}</th><th scope="col">{{ __('Total') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($orders as $order)
        <tr>
            <td class="mono">#{{ $order->id }}</td>
            <td class="rowlink"><a href="{{ route('admin.users.show', $order->user) }}">{{ $order->user->name }}</a></td>
            <td class="mono">{{ $order->items_count ?? $order->items->count() }}</td>
            <td class="mono">{{ $order->total }} {{ $order->currency }}</td>
            <td><span class="badge {{ $order->status }}">{{ __($order->status) }}</span></td>
            <td><a href="{{ route('admin.orders.show', $order) }}">{{ __('View') }}</a></td>
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $orders->links() }}
@endsection
