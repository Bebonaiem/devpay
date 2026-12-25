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
    @role('admin|support')
    <div class="card">
        <h2>{{ __('Add reply') }}</h2>
        <form method="POST" action="{{ route('admin.canned.store') }}">
            @csrf
            <label>{{ __('Title') }}</label><input name="title" required placeholder="{{ __('e.g. Node maintenance notice') }}">
            <label>{{ __('Body') }}</label><textarea name="body" rows="4" required></textarea>
            <button class="btn" type="submit">{{ __('Add reply') }}</button>
        </form>
    </div>
    @endrole
    <div class="card flat">
        <h2>{{ __('Saved') }}</h2>
        <table>
            <thead><tr><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead><tbody>
            @forelse($replies as $reply)
                <tr><td><b>{{ $reply->title }}</b><br><small class="mut">{{ \Illuminate\Support\Str::limit($reply->body, 90) }}</small></td>
                <td>@role('admin|support')<form class="inline" method="POST" action="{{ route('admin.canned.destroy', $reply) }}" data-confirm="{{ __('Delete?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>@else<span class="mut">—</span>@endrole</td></tr>
            @empty
                <tr><td colspan="2"><div class="empty">@include('admin.partials.icon', ['name' => 'chat']){{ __('No canned replies yet.') }}</div></td></tr>
            @endforelse
        </tbody></table>
        {{ $replies->links() }}
    </div>
</div>
@endsection
