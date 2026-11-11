@extends('admin.layout')
@section('title', __('Canned replies'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Support') }}</div>
        <h1>{{ __('Canned replies') }}</h1>
        <p class="sub">{{ __('One-click inserts on any ticket reply.') }}</p>
    </div>
</div>
<div class="grid2">
    <div class="card">
        <h3>{{ __('Add reply') }}</h3>
        <form method="POST" action="{{ route('admin.canned.store') }}">
            @csrf
            <label>{{ __('Title') }}</label><input name="title" required placeholder="{{ __('e.g. Node maintenance notice') }}">
            <label>{{ __('Body') }}</label><textarea name="body" rows="4" required></textarea>
            <button class="btn">{{ __('Add reply') }}</button>
        </form>
    </div>
    <div class="card flat">
        <h3>{{ __('Saved') }}</h3>
        <table>
            <tr><th>{{ __('Title') }}</th><th></th></tr>
            @forelse($replies as $reply)
                <tr><td><b>{{ $reply->title }}</b><br><small class="mut">{{ \Illuminate\Support\Str::limit($reply->body, 90) }}</small></td>
                <td><form class="inline" method="POST" action="{{ route('admin.canned.destroy', $reply) }}" onsubmit="return confirm('{{ __('Delete?') }}')">@csrf @method('DELETE')<button class="btn danger">{{ __('Delete') }}</button></form></td></tr>
            @empty
                <tr><td colspan="2"><div class="empty">@include('admin.partials.icon', ['name' => 'chat']){{ __('No canned replies yet.') }}</div></td></tr>
            @endforelse
        </table>
        {{ $replies->links() }}
    </div>
</div>
@endsection
