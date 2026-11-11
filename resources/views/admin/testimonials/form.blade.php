@extends('admin.layout')
@section('title', $testimonial->exists ? __('Edit testimonial') : __('New testimonial'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.testimonials.index') }}">{{ __('Testimonials') }}</a> / {{ $testimonial->exists ? __('Edit') : __('New') }}</div>
        <h1>{{ $testimonial->exists ? __('Edit testimonial') : __('New testimonial') }}</h1>
    </div>
    @if($testimonial->exists)
        <div class="actions"><form class="inline" method="POST" action="{{ route('admin.testimonials.destroy', $testimonial) }}" onsubmit="return confirm('{{ __('Delete?') }}')">@csrf @method('DELETE')<button class="btn danger">{{ __('Delete') }}</button></form></div>
    @endif
</div>
<div class="card" style="max-width:680px">
<form method="POST" action="{{ $testimonial->exists ? route('admin.testimonials.update', $testimonial) : route('admin.testimonials.store') }}">
    @csrf @if($testimonial->exists) @method('PUT') @endif
    <div class="grid2">
        <div><label>{{ __('Name') }}</label><input name="name" value="{{ old('name', $testimonial->name) }}" required></div>
        <div><label>{{ __('Rating (1-5)') }}</label><input name="rating" type="number" min="1" max="5" value="{{ old('rating', $testimonial->rating ?? 5) }}"></div>
    </div>
    <div><label>{{ __('Photo URL') }}</label><input name="avatar" type="url" dir="ltr" placeholder="https://…" value="{{ old('avatar', $testimonial->avatar) }}"></div>
    @php($transValues = [])
    @foreach(array_keys($testimonial->text ?? []) as $lc)
        @php($transValues[$lc] = ['text' => ($testimonial->text ?? [])[$lc] ?? ''])
    @endforeach
    @include('admin.partials.translatable', [
        'name' => 'trans',
        'locales' => $locales,
        'extras' => $extras,
        'default' => $defaultLocale,
        'values' => $transValues,
        'fields' => [
            ['key' => 'text', 'label' => __('Text'), 'type' => 'textarea', 'required' => true],
        ],
    ])
    <div class="grid2">
        <div><label>{{ __('Sort') }}</label><input name="sort" type="number" value="{{ old('sort', $testimonial->sort ?? 0) }}"></div>
        <div style="display:flex;align-items:flex-end"><label><input type="checkbox" name="active" value="1" @checked(old('active', $testimonial->active ?? true))> {{ __('Active') }}</label></div>
    </div>
    <button class="btn">{{ __('Save') }}</button>
</form>
</div>
@endsection
