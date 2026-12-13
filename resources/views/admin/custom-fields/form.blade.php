@extends('admin.layout')
@section('title', $field->exists ? __('Edit custom field') : __('New custom field'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.custom-fields.index') }}">{{ __('Custom fields') }}</a> / {{ $field->exists ? $field->label : __('New') }}</div>
        <h1>{{ $field->exists ? $field->label : __('New custom field') }}</h1>
    </div>
    @if($field->exists)
        <div class="actions">
            <form class="inline" method="POST" action="{{ route('admin.custom-fields.destroy', $field) }}" data-confirm="{{ __('Delete this custom field and its stored values?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
        </div>
    @endif
</div>
<div class="card" style="max-width:680px">
    <form method="POST" action="{{ $field->exists ? route('admin.custom-fields.update', $field) : route('admin.custom-fields.store') }}">
        @csrf @if($field->exists) @method('PUT') @endif
        <label for="cf-label">{{ __('Label') }}</label>
        <input id="cf-label" type="text" name="label" required value="{{ old('label', $field->label) }}">
        <label for="cf-name">{{ __('Name') }} <small class="mut">({{ __('machine key, letters/dashes/underscores') }})</small></label>
        <input id="cf-name" type="text" name="name" required value="{{ old('name', $field->name) }}">
        <label for="cf-type">{{ __('Type') }}</label>
        <select id="cf-type" name="type">
            @foreach(['text', 'number', 'select', 'checkbox', 'textarea'] as $t)
                <option value="{{ $t }}" @selected(old('type', $field->type) === $t)>{{ $t }}</option>
            @endforeach
        </select>
        <label for="cf-options">{{ __('Options') }} <small class="mut">({{ __('one per line, select only') }})</small></label>
        <textarea id="cf-options" name="options_text" rows="4">{{ old('options_text', implode("\n", $field->options ?? [])) }}</textarea>
        <div class="grid3">
            <div><label><input type="checkbox" name="required" value="1" @checked(old('required', $field->required))> {{ __('Required') }}</label></div>
            <div><label><input type="checkbox" name="active" value="1" @checked(old('active', $field->active ?? true))> {{ __('Active') }}</label></div>
            <div><label for="cf-sort">{{ __('Sort') }}</label><input id="cf-sort" type="number" min="0" name="sort" value="{{ old('sort', $field->sort ?? 0) }}"></div>
        </div>
        <button class="btn" type="submit">{{ __('Save custom field') }}</button>
    </form>
</div>
@endsection
