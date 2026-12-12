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
<table>
    <thead><tr><th scope="col">{{ __('Image') }}</th><th scope="col">{{ __('Product') }}</th><th scope="col">{{ __('Server') }}</th><th scope="col">{{ __('Cycles') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($products as $p)
        <tr>
            <td>@if($p->image)<img src="{{ $p->imageUrl() }}" alt="" style="width:72px;height:40px;object-fit:cover;border-radius:6px">@endif</td>
            <td class="rowlink"><a href="{{ route('admin.products.edit', $p) }}">{{ $p->name() }}</a><br><small class="mut mono">{{ $p->slug }}</small></td>
            <td><span class="badge">{{ $p->server_type }}</span></td>
            <td>@foreach($p->prices as $price)<span class="badge">{{ $price->cycle }} · {{ $price->price }}</span> @endforeach</td>
            <td><span class="badge {{ $p->active ? 'active' : 'closed' }}">{{ $p->active ? __('live') : __('hidden') }}</span></td>
            <td><a href="{{ route('admin.products.edit', $p) }}">{{ __('Edit') }}</a></td>
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $products->links() }}
@endsection
