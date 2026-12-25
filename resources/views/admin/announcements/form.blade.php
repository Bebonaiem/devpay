@extends('admin.layout')
@section('title', $announcement->exists ? __('Edit announcement') : __('New announcement'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.announcements.index') }}">{{ __('Announcements') }}</a> / {{ $announcement->exists ? __('Edit') : __('New') }}</div>
        <h1>{{ $announcement->exists ? __('Edit announcement') : __('New announcement') }}</h1>
    </div>
    @if($announcement->exists)
        <div class="actions"><form class="inline" method="POST" action="{{ route('admin.announcements.destroy', $announcement) }}" data-confirm="{{ __('Delete?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form></div>
    @endif
</div>
<div class="card" style="max-width:680px">
<form method="POST" action="{{ $announcement->exists ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}">
    @csrf @if($announcement->exists) @method('PUT') @endif
    <div class="grid2">
        @php($transValues = [])
        @foreach(array_unique(array_merge(array_keys($announcement->title ?? []), array_keys($announcement->body ?? []))) as $lc)
            @php($transValues[$lc] = ['title' => ($announcement->title ?? [])[$lc] ?? '', 'body' => ($announcement->body ?? [])[$lc] ?? ''])
        @endforeach
        <div style="grid-column:1/-1">
        @include('admin.partials.translatable', [
            'name' => 'trans',
            'locales' => $locales,
            'extras' => $extras,
            'default' => $defaultLocale,
            'values' => $transValues,
            'fields' => [
                ['key' => 'title', 'label' => __('Title'), 'type' => 'text', 'required' => true],
                ['key' => 'body', 'label' => __('Body'), 'type' => 'textarea'],
            ],
        ])
        </div>
        <div><label for="f-type">{{ __('Type') }}</label><select id="f-type" name="type"><option value="info" @selected($announcement->type === 'info')>Info</option><option value="warning" @selected($announcement->type === 'warning')>Warning</option><option value="danger" @selected($announcement->type === 'danger')>Danger</option></select></div>
        <div><label for="f-starts-at">{{ __('Starts at') }}</label><input id="f-starts-at" name="starts_at" type="date" value="{{ old('starts_at', $announcement->starts_at?->format('Y-m-d')) }}"></div>
        <div><label for="f-ends-at">{{ __('Ends at') }}</label><input id="f-ends-at" name="ends_at" type="date" value="{{ old('ends_at', $announcement->ends_at?->format('Y-m-d')) }}"></div>
        <div><label for="f-audience">{{ __('Audience') }}</label><select id="f-audience" name="audience"><option value="all" @selected(old('audience', $announcement->audience ?? 'all') === 'all')>{{ __('Everyone') }}</option><option value="clients" @selected(old('audience', $announcement->audience ?? '') === 'clients')>{{ __('Clients only') }}</option><option value="staff" @selected(old('audience', $announcement->audience ?? '') === 'staff')>{{ __('Staff only') }}</option></select></div>
    </div>
    <label><input type="checkbox" name="active" value="1" @checked(old('active', $announcement->active ?? true))> {{ __('Active') }}</label>
    <br><button class="btn" type="submit">{{ __('Save') }}</button>
</form>
</div>
@endsection
