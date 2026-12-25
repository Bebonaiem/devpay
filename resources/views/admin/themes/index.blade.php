@extends('admin.layout')
@section('title', __('Themes'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Extensions') }}</div>
        <h1>{{ __('Themes') }}</h1>
        <p class="sub">{{ __('Drop a folder into :dir — it appears here, activate with one click.', ['dir' => 'themes/']) }}</p>
    </div>
</div>
<div class="grid3">
    @foreach($themes as $theme)
        <div class="card" style="{{ $theme['active'] ? 'border-color:var(--amb)' : '' }}">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <h2 style="margin:0">{{ $theme['name'] }}</h2>
                @if($theme['active'])<span class="badge active">{{ __('active') }}</span>@endif
            </div>
            <p class="mut mono" style="font-size:.78rem">v{{ $theme['version'] }} · {{ __('by :author', ['author' => $theme['author'] ?: '—']) }} · <code>{{ $theme['slug'] }}</code></p>
            @unless($theme['active'])
                @role('admin')<form class="inline" method="POST" action="{{ route('admin.themes.activate', $theme['slug']) }}">@csrf<button class="btn" type="submit">{{ __('Activate') }}</button></form>@endrole
            @endunless
        </div>
    @endforeach
</div>
@endsection
