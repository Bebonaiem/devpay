@extends('admin.layout')
@section('title', __('Extensions'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Extensions') }}</div>
        <h1>{{ __('Extensions') }}</h1>
        <p class="sub">{{ __('Add-on modules that hook into lifecycle events. Upload a zip (server, gateway or other extension) or drop a folder into extensions/Others.') }}</p>
    </div>
</div>

<div class="card" style="max-width:680px">
    <h2>{{ __('Upload extension') }}</h2>
    <form method="POST" action="{{ route('admin.extensions.upload') }}" enctype="multipart/form-data">
        @csrf
        <label for="ext-file">{{ __('Extension zip') }}</label>
        <input id="ext-file" type="file" name="extension" accept=".zip" required>
        @if($errors->has('extension'))<div class="small" style="color:var(--bad)">{{ $errors->first('extension') }}</div>@endif
        <button class="btn" type="submit">{{ __('Install extension') }}</button>
    </form>
</div>

<div class="card">
    @forelse($extensions as $ext)
        <div class="ext">
            <div class="logo">{{ mb_substr($ext['name'], 0, 1) }}</div>
            <div class="grow">
                <b>{{ $ext['name'] }} <small class="mut mono">v{{ $ext['version'] }}</small></b>
                <small>{{ __('by :author', ['author' => $ext['author'] ?: '—']) }} · <code>{{ $ext['slug'] }}</code></small>
            </div>
            <span class="badge {{ $ext['enabled'] ? 'active' : 'closed' }}">{{ $ext['enabled'] ? __('enabled') : __('disabled') }}</span>
            <form class="inline" method="POST" action="{{ route('admin.extensions.toggle', $ext['slug']) }}">@csrf<button class="btn secondary" type="submit">{{ $ext['enabled'] ? __('Disable') : __('Enable') }}</button></form>
            <form class="inline" method="POST" action="{{ route('admin.extensions.destroy', $ext['slug']) }}" data-confirm="{{ __('Delete this extension and its files?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
        </div>
    @empty
        <div class="empty">{{ __('No other extensions installed yet.') }}</div>
    @endforelse
</div>
@endsection
