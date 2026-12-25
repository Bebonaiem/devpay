@extends('admin.layout')
@section('title', $faq->exists ? __('Edit FAQ') : __('New FAQ'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.faqs.index') }}">{{ __('FAQs') }}</a> / {{ $faq->exists ? __('Edit') : __('New') }}</div>
        <h1>{{ $faq->exists ? __('Edit FAQ') : __('New FAQ') }}</h1>
    </div>
    @if($faq->exists)
        <div class="actions"><form class="inline" method="POST" action="{{ route('admin.faqs.destroy', $faq) }}" data-confirm="{{ __('Delete?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form></div>
    @endif
</div>
<div class="card" style="max-width:680px">
<form method="POST" action="{{ $faq->exists ? route('admin.faqs.update', $faq) : route('admin.faqs.store') }}">
    @csrf @if($faq->exists) @method('PUT') @endif
    @php($transValues = [])
    @foreach(array_unique(array_merge(array_keys($faq->question ?? []), array_keys($faq->answer ?? []))) as $lc)
        @php($transValues[$lc] = ['question' => ($faq->question ?? [])[$lc] ?? '', 'answer' => ($faq->answer ?? [])[$lc] ?? ''])
    @endforeach
    @include('admin.partials.translatable', [
        'name' => 'trans',
        'locales' => $locales,
        'extras' => $extras,
        'default' => $defaultLocale,
        'values' => $transValues,
        'fields' => [
            ['key' => 'question', 'label' => __('Question'), 'type' => 'text', 'required' => true],
            ['key' => 'answer', 'label' => __('Answer'), 'type' => 'textarea'],
        ],
    ])
    <div class="grid2">
        <div><label for="f-sort">{{ __('Sort') }}</label><input id="f-sort" name="sort" type="number" value="{{ old('sort', $faq->sort ?? 0) }}"></div>
        <div style="display:flex;align-items:flex-end"><label><input type="checkbox" name="active" value="1" @checked(old('active', $faq->active ?? true))> {{ __('Active') }}</label></div>
    </div>
    <button class="btn" type="submit">{{ __('Save') }}</button>
</form>
</div>
@endsection
