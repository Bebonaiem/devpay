@extends('admin.layout')
@section('title', __('Notification templates'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Notification templates') }}</h1>
        <p class="sub">{{ __('Edit subjects, or switch each event off entirely.') }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">{{ __('Event') }}</th><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Mail') }}</th><th scope="col">{{ __('Channels') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
    @foreach($templates as $t)
        <tr>
            <td class="mono">{{ $t->event }}</td>
            <td>{{ $t->name }}</td>
            <td>{{ $t->mail_enabled ? __('on') : __('off') }}</td>
            <td>{{ $t->channels_enabled ? __('on') : __('off') }}</td>
            <td><span class="badge {{ $t->active ? 'active' : 'closed' }}">{{ $t->active ? __('on') : __('off') }}</span></td>
            @role('admin')<td><a href="{{ route('admin.notifications.edit', $t) }}">{{ __('Edit') }}</a></td>@endrole
        </tr>
    @endforeach
</tbody></table>
</div>
{{ $templates->links() }}
@endsection
