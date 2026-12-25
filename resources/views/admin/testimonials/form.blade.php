@extends('admin.layout')
@section('title', $testimonial->exists ? __('Edit testimonial') : __('New testimonial'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.testimonials.index') }}">{{ __('Testimonials') }}</a> / {{ $testimonial->exists ? __('Edit') : __('New') }}</div>
        <h1>{{ $testimonial->exists ? __('Edit testimonial') : __('New testimonial') }}</h1>
    </div>
    @if($testimonial->exists)
        <div class="actions"><form class="inline" method="POST" action="{{ route('admin.testimonials.destroy', $testimonial) }}" data-confirm="{{ __('Delete?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form></div>
    @endif
</div>
<div class="card" style="max-width:680px">
<form method="POST" enctype="multipart/form-data" action="{{ $testimonial->exists ? route('admin.testimonials.update', $testimonial) : route('admin.testimonials.store') }}">
    @csrf @if($testimonial->exists) @method('PUT') @endif
    <div class="grid2">
        <div><label for="f-name">{{ __('Name') }}</label><input id="f-name" name="name" value="{{ old('name', $testimonial->name) }}" required></div>
        <div><label for="f-rating">{{ __('Rating (1-5)') }}</label><input id="f-rating" name="rating" type="number" min="1" max="5" value="{{ old('rating', $testimonial->rating ?? 5) }}"></div>
    </div>
    <label for="t-avatar-file">{{ __('Photo') }} <small class="mut">({{ __('JPG, PNG or WebP up to 2MB — replacing deletes the old one') }})</small></label>
    <div class="imgdrop" id="t-imgdrop">
        <input type="file" name="avatar_file" id="t-avatar-file" accept="image/*" hidden>
        <div class="imgdrop-preview" id="t-imgdrop-preview" style="width:106px;height:106px;border-radius:50%">
            @if($testimonial->avatarUrl())
                <img src="{{ $testimonial->avatarUrl() }}" alt="">
                <span class="imgdrop-tag">{{ __('Current image') }}</span>
            @else
                <span class="imgdrop-empty">@include('admin.partials.icon', ['name' => 'image'])</span>
            @endif
        </div>
        <div class="imgdrop-body">
            <b>{{ __('Drop an image here, or browse') }}</b>
            <small class="mut">{{ __('Preview appears instantly — saving applies it.') }}</small>
        </div>
    </div>
    @if($testimonial->avatar)
        <label style="margin-bottom:10px"><input type="checkbox" name="remove_avatar" value="1"> {{ __('Remove') }}</label>
    @endif
    @php($avatarUrlValue = str_starts_with((string) ($testimonial->avatar ?? ''), 'testimonials/') ? '' : ($testimonial->avatar ?? ''))
    <div><label for="f-avatar-url">{{ __('Photo URL') }}</label><input id="f-avatar-url" name="avatar" type="text" dir="ltr" placeholder="https://… or /images/…" value="{{ old('avatar', $avatarUrlValue) }}"></div>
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
        <div><label for="f-sort">{{ __('Sort') }}</label><input id="f-sort" name="sort" type="number" value="{{ old('sort', $testimonial->sort ?? 0) }}"></div>
        <div style="display:flex;align-items:flex-end"><label><input type="checkbox" name="active" value="1" @checked(old('active', $testimonial->active ?? true))> {{ __('Active') }}</label></div>
    </div>
    <button class="btn" type="submit">{{ __('Save') }}</button>
</form>
</div>
<script>
(function () {
    var zone = document.getElementById('t-imgdrop');
    var input = document.getElementById('t-avatar-file');
    var preview = document.getElementById('t-imgdrop-preview');
    if (!zone || !input) return;
    zone.addEventListener('click', function () { input.click(); });
    zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('over'); });
    zone.addEventListener('dragleave', function () { zone.classList.remove('over'); });
    zone.addEventListener('drop', function (e) {
        e.preventDefault(); zone.classList.remove('over');
        if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; show(); }
    });
    input.addEventListener('change', show);
    function show() {
        var file = input.files[0];
        if (!file || !file.type.startsWith('image/')) return;
        var img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        preview.innerHTML = '';
        preview.appendChild(img);
        var tag = document.createElement('span');
        tag.className = 'imgdrop-tag new';
        tag.textContent = @js(__('New — saved on submit'));
        preview.appendChild(tag);
    }
})();
</script>
@endsection
