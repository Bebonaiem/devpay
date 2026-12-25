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
    <thead><tr><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Audience') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Window') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Dismissals') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($announcements as $a)
        <tr>
            <td class="rowlink">@role('admin|support')<a href="{{ route('admin.announcements.edit', $a) }}">{{ $a->title() }}</a>@else{{ $a->title() }}@endrole</td>
            <td><span class="badge">{{ ['all' => __('Everyone'), 'clients' => __('Clients only'), 'staff' => __('Staff only')][$a->audience] ?? $a->audience }}</span></td>
            <td><span class="badge">{{ __($a->type) }}</span></td>
            <td class="mono mut">{{ $a->starts_at?->format('Y-m-d') ?? '—' }} → {{ $a->ends_at?->format('Y-m-d') ?? '—' }}</td>
            <td><span class="badge {{ $a->active ? 'active' : 'closed' }}">{{ $a->active ? __('on') : __('off') }}</span></td>
            <td class="mono mut">{{ $a->dismissed_by_count }}</td>
            <td>@role('admin|support')<a href="{{ route('admin.announcements.edit', $a) }}">{{ __('Edit') }}</a>@else<span class="mut">—</span>@endrole</td>
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $announcements->links() }}
@endsection
