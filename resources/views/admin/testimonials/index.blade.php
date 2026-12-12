@extends('admin.layout')
@section('title', __('Testimonials'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Support') }}</div>
        <h1>{{ __('Testimonials') }}</h1>
        <p class="sub">{{ __('Social proof on the homepage.') }}</p>
    </div>
    @role('admin|support')<div class="actions"><a class="btn" href="{{ route('admin.testimonials.create') }}">+ {{ __('New') }}</a></div>@endrole
</div>
<div class="card flat">
<table>
    <tr><th>{{ __('Name') }}</th><th>{{ __('Text') }}</th><th>{{ __('Rating') }}</th><th>{{ __('Status') }}</th><th></th></tr>
    @foreach($testimonials as $t)
        <tr>
            <td><b>{{ $t->name }}</b></td>
            <td class="mut">{{ \Illuminate\Support\Str::limit($t->text(), 80) }}</td>
            <td><span class="stars">@for($i = 0; $i < max(0, min(5, $t->rating)); $i++)@include('admin.partials.icon', ['name' => 'star'])@endfor</span></td>
            <td><span class="badge {{ $t->active ? 'active' : 'closed' }}">{{ $t->active ? __('on') : __('off') }}</span></td>
            <td><a href="{{ route('admin.testimonials.edit', $t) }}">{{ __('Edit') }}</a></td>
        </tr>
    @endforeach
</table>
</div>
{{ $testimonials->links() }}
@endsection
