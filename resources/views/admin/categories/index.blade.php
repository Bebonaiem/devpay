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
    <thead><tr><th scope="col">{{ __('Category') }}</th><th scope="col">{{ __('Products') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($categories as $c)
        <tr>
            <td class="rowlink">@role('admin')<a href="{{ route('admin.categories.edit', $c) }}">{{ $c->name() }}</a>@else{{ $c->name() }}@endrole<br><small class="mut mono">{{ $c->slug }}</small></td>
            <td class="mono">{{ $c->products_count }}</td>
            <td><span class="badge {{ $c->active ? 'active' : 'closed' }}">{{ $c->active ? __('on') : __('off') }}</span></td>
            <td>@role('admin')<a href="{{ route('admin.categories.edit', $c) }}">{{ __('Edit') }}</a>@else<span class="mut">—</span>@endrole</td>
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $categories->links() }}
@endsection
