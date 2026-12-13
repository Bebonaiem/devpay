@extends('admin.layout')
@section('title', $category->exists ? __('Edit category') : __('New category'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.categories.index') }}">{{ __('Categories') }}</a> / {{ $category->exists ? __('Edit') : __('New') }}</div>
        <h1>{{ $category->exists ? $category->name() : __('New category') }}</h1>
    </div>
    @if($category->exists)
        <div class="actions"><form class="inline" method="POST" action="{{ route('admin.categories.destroy', $category) }}" data-confirm="{{ __('Delete? Products keep working, they just lose the category.') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form></div>
    @endif
</div>
<div class="card" style="max-width:680px">
<form method="POST" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}">
    @csrf @if($category->exists) @method('PUT') @endif
    @php($transValues = [])
    @foreach(array_keys($category->name ?? []) as $lc)
        @php($transValues[$lc] = ['name' => ($category->name ?? [])[$lc] ?? ''])
    @endforeach
    @include('admin.partials.translatable', [
        'name' => 'trans',
        'locales' => $locales,
        'extras' => $extras,
        'default' => $defaultLocale,
        'values' => $transValues,
        'fields' => [
            ['key' => 'name', 'label' => __('Name'), 'type' => 'text', 'required' => true],
        ],
    ])
    <div class="grid2">
        <div><label for="f-sort">{{ __('Sort') }}</label><input id="f-sort" name="sort" type="number" value="{{ old('sort', $category->sort ?? 0) }}"></div>
        <div style="display:flex;align-items:flex-end"><label><input type="checkbox" name="active" value="1" @checked(old('active', $category->active ?? true))> {{ __('Active') }}</label></div>
    </div>
    <button class="btn" type="submit">{{ __('Save category') }}</button>
</form>
</div>
@endsection
