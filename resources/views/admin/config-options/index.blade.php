@extends('admin.layout')
@section('title', __('Config options'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Catalog') }}</div>
        <h1>{{ __('Config options') }}</h1>
        <p class="sub">{{ $options->total() === 1 ? __('1 add-on customers can pick at checkout.') : __(':n add-ons customers can pick at checkout.', ['n' => $options->total()]) }}</p>
    </div>
    <div class="actions"><a class="btn" href="{{ route('admin.config-options.create') }}">+ {{ __('New option') }}</a></div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Products') }}</th><th scope="col">{{ __('Required') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($options as $o)
        <tr>
            <td><b>{{ $o->name() }}</b></td>
            <td class="mono">{{ __($o->type) }}</td>
            <td class="mono">{{ $o->products_count }}</td>
            <td>{{ $o->required ? __('Yes') : __('No') }}</td>
            <td><span class="badge {{ $o->active ? 'active' : 'closed' }}">{{ $o->active ? __('on') : __('off') }}</span></td>
            <td><a href="{{ route('admin.config-options.edit', $o) }}">{{ __('Edit') }}</a></td>
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $options->links() }}
@endsection
