@extends('admin.layout')
@section('title', __('Announcements'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Support') }}</div>
        <h1>{{ __('Announcements') }}</h1>
        <p class="sub">{{ __('Banners on the storefront — maintenance windows, promos, outages.') }}</p>
    </div>
    @role('admin|support')<div class="actions"><a class="btn" href="{{ route('admin.announcements.create') }}">+ {{ __('New') }}</a></div>@endrole
</div>
<div class="card flat">
<table>
    <tr><th>{{ __('Title') }}</th><th>{{ __('Type') }}</th><th>{{ __('Window') }}</th><th>{{ __('Status') }}</th><th></th></tr>
    @foreach($announcements as $a)
        <tr>
            <td class="rowlink"><a href="{{ route('admin.announcements.edit', $a) }}">{{ $a->title() }}</a></td>
            <td><span class="badge">{{ __($a->type) }}</span></td>
            <td class="mono mut">{{ $a->starts_at?->format('Y-m-d') ?? '—' }} → {{ $a->ends_at?->format('Y-m-d') ?? '—' }}</td>
            <td><span class="badge {{ $a->active ? 'active' : 'closed' }}">{{ $a->active ? __('on') : __('off') }}</span></td>
            <td><a href="{{ route('admin.announcements.edit', $a) }}">{{ __('Edit') }}</a></td>
        </tr>
    @endforeach
</table>
</div>
{{ $announcements->links() }}
@endsection
