@extends('admin.layout')
@section('title', __('Categories'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Catalog') }}</div>
        <h1>{{ __('Categories') }}</h1>
        <p class="sub">{{ __('Group plans so customers find them faster.') }}</p>
    </div>
    @role('admin')<div class="actions"><a class="btn" href="{{ route('admin.categories.create') }}">+ {{ __('New category') }}</a></div>@endrole
</div>
<div class="card flat">
<table>
    <tr><th>{{ __('Category') }}</th><th>{{ __('Products') }}</th><th>{{ __('Status') }}</th><th></th></tr>
    @foreach($categories as $c)
        <tr>
            <td class="rowlink"><a href="{{ route('admin.categories.edit', $c) }}">{{ $c->name() }}</a><br><small class="mut mono">{{ $c->slug }}</small></td>
            <td class="mono">{{ $c->products_count }}</td>
            <td><span class="badge {{ $c->active ? 'active' : 'closed' }}">{{ $c->active ? __('on') : __('off') }}</span></td>
            <td><a href="{{ route('admin.categories.edit', $c) }}">{{ __('Edit') }}</a></td>
        </tr>
    @endforeach
</table>
</div>
{{ $categories->links() }}
@endsection
