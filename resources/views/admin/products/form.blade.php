@extends('admin.layout')
@section('title', $product->exists ? __('Edit product') : __('New product'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.products.index') }}">{{ __('Products') }}</a> / {{ $product->exists ? __('Edit') : __('New') }}</div>
        <h1>{{ $product->exists ? $product->name() : __('New product') }}</h1>
        <p class="sub">{{ __('What the customer sees, what the panel provisions, what it costs.') }}</p>
    </div>
    <div class="actions">
        @if($product->exists)
            <form class="inline" method="POST" action="{{ route('admin.products.destroy', $product) }}" data-confirm="{{ __('Delete this product?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form>
        @endif
    </div>
</div>

<form method="POST" action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}" enctype="multipart/form-data">
@csrf @if($product->exists) @method('PUT') @endif
<div class="split">
<div>
    <div class="card">
        <h2>{{ __('Storefront') }}</h2>
        <label for="f-image">{{ __('Product image') }} <small class="mut">({{ __('JPG, PNG or WebP up to 2MB — replacing deletes the old one') }})</small></label>
        <div class="imgdrop" id="imgdrop">
            <input type="file" name="image" id="f-image" accept="image/*" hidden>
            <div class="imgdrop-preview" id="imgdrop-preview">
                @if($product->image)
                    <img src="{{ $product->imageUrl() }}" alt="">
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
        @php($transValues = [])
        @foreach(array_unique(array_merge(array_keys($product->name ?? []), array_keys($product->description ?? []))) as $lc)
            @php($transValues[$lc] = ['name' => ($product->name ?? [])[$lc] ?? '', 'description' => ($product->description ?? [])[$lc] ?? ''])
        @endforeach
        @include('admin.partials.translatable', [
            'name' => 'trans',
            'locales' => $locales,
            'extras' => $extras,
            'default' => $defaultLocale,
            'values' => $transValues,
            'fields' => [
                ['key' => 'name', 'label' => __('Name'), 'type' => 'text', 'required' => true],
                ['key' => 'description', 'label' => __('Description'), 'type' => 'textarea'],
            ],
        ])
        <div class="grid3">
            <div><label><input type="checkbox" name="active" value="1" @checked(old('active', $product->active ?? true))> {{ __('Active') }}</label></div>
            <div><label><input type="checkbox" name="featured" value="1" @checked(old('featured', $product->featured))> {{ __('Featured') }}</label></div>
            <div><label for="f-sort">{{ __('Sort') }}</label><input id="f-sort" name="sort" type="number" value="{{ old('sort', $product->sort ?? 0) }}"></div>
            <div><label for="f-stock">{{ __('Stock') }} <small class="mut">({{ __('empty = unlimited') }})</small></label><input id="f-stock" name="stock" type="number" min="0" value="{{ old('stock', $product->stock) }}"></div>
        </div>
        <div><label for="f-category">{{ __('Category') }}</label>
            <select id="f-category" name="category_id">
                <option value="">— {{ __('None') }} —</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected((string) old('category_id', $product->category_id ?? '') === (string) $cat->id)>{{ $cat->name() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="card">
        <h2>{{ __('Pricing') }} <small class="mut">({{ __('base currency, empty = cycle disabled') }})</small></h2>
        <div class="grid3">
            @foreach(config('devliopay.cycles') as $cycle => $days)
                <div><label for="f-price-{{ $cycle }}">{{ $cycle }} <span class="mut">· {{ $days }}d</span></label><input id="f-price-{{ $cycle }}" name="prices[{{ $cycle }}]" value="{{ old('prices.'.$cycle, $product->prices->firstWhere('cycle', $cycle)?->price) }}" placeholder="—"></div>
            @endforeach
        </div>
        <label for="f-setup-fee">{{ __('Setup fee (charged once)') }}</label><input id="f-setup-fee" name="setup_fee" value="{{ old('setup_fee', $product->setup_fee) }}">
    </div>

    @if(!empty($customFields ?? []))
    <div class="card">
        <h2>{{ __('Custom fields') }}</h2>
        @foreach($customFields as $cf)
            @php($cval = old('custom.'.$cf->id, $customValues[$cf->name] ?? ''))
            @if($cf->type === 'checkbox')
                <div><label><input id="cf-{{ $cf->id }}" type="checkbox" name="custom[{{ $cf->id }}]" value="1" @checked(!empty($cval) && $cval !== '0')> {{ $cf->label }}@if($cf->required) * @endif</label></div>
            @elseif($cf->type === 'select')
                <div>
                    <label for="cf-{{ $cf->id }}">{{ $cf->label }}@if($cf->required) * @endif</label>
                    <select id="cf-{{ $cf->id }}" name="custom[{{ $cf->id }}]">
                        <option value="">— {{ __('Select') }} —</option>
                        @foreach(($cf->options ?? []) as $opt)
                            <option value="{{ $opt }}" @selected((string) $cval === (string) $opt)>{{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif($cf->type === 'textarea')
                <div>
                    <label for="cf-{{ $cf->id }}">{{ $cf->label }}@if($cf->required) * @endif</label>
                    <textarea id="cf-{{ $cf->id }}" name="custom[{{ $cf->id }}]" rows="3">{{ $cval }}</textarea>
                </div>
            @else
                <div>
                    <label for="cf-{{ $cf->id }}">{{ $cf->label }}@if($cf->required) * @endif</label>
                    <input id="cf-{{ $cf->id }}" type="{{ $cf->type === 'number' ? 'number' : 'text' }}" name="custom[{{ $cf->id }}]" value="{{ $cval }}">
                </div>
            @endif
        @endforeach
    </div>
    @endif

    <div class="card">
        <h2>{{ __('Provisioning') }}</h2>
        <label for="server_type">{{ __('Server type') }}</label>
        <select name="server_type" id="server_type" data-current="{{ $panelType ?? 'none' }}">
            <option value="none" @selected(($panelType ?? 'none') === 'none')>{{ __('None (no provisioning)') }}</option>
            @foreach($serverTypes as $st)
                <option value="{{ $st['slug'] }}" @selected(($panelType ?? '') === $st['slug'])>{{ $st['name'] }}</option>
            @endforeach
        </select>

        @if(($panelType ?? 'none') !== 'none' && !empty($serverInstances ?? []))
            <div>
                <label for="f-server_instance">{{ __('Server instance') }}</label>
                <select name="server_instance_id" id="f-server_instance">
                    <option value="">— {{ __('Default') }} ({{ $panelType }}) —</option>
                    @foreach($serverInstances as $si)
                        <option value="{{ $si->id }}" @selected((string) old('server_instance_id', $product->server_instance_id ?? '') === (string) $si->id)>{{ $si->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if(!empty($panelError))
            <div class="notice error" role="alert" style="margin-bottom:12px">{{ $panelError }}</div>
        @endif

        @if(!empty($panelFields))
            @php($saved = old('settings', $product->settings ?? []))
            <div class="grid2">
                @foreach($panelFields as $field)
                    @php($fname = $field['name'])
                    @php($fval = $saved[$fname] ?? ($field['default'] ?? null))
                    @php($fid = 'f-'.$fname)
                    @if(($field['type'] ?? 'text') === 'checkbox')
                        <div>
                            <label><input id="{{ $fid }}" type="checkbox" name="settings[{{ $fname }}]" value="1" @checked(!empty($fval)) @disabled(!empty($field['disabled']))> {{ __($field['label']) }}</label>
                            @if(!empty($field['description']))<div class="small mut">{{ __($field['description']) }}</div>@endif
                        </div>
                    @elseif(($field['type'] ?? '') === 'select')
                        <div>
                            <label for="{{ $fid }}">{{ __($field['label']) }}@if(!empty($field['suffix'])) <span class="mut">({{ $field['suffix'] }})</span>@endif</label>
                            <select id="{{ $fid }}" name="settings[{{ $fname }}]@if(!empty($field['multiple']))[]@endif" @if(!empty($field['multiple'])) multiple @endif @disabled(!empty($field['disabled']))>
                                <option value="">— {{ __('Select') }} —</option>
                                @foreach(($field['options'] ?? []) as $oid => $olabel)
                                    <option value="{{ $oid }}" @selected(!empty($field['multiple']) ? in_array((string) $oid, array_map('strval', (array) $fval), true) : (string) $fval === (string) $oid)>{{ $olabel }}</option>
                                @endforeach
                            </select>
                            @if(!empty($field['description']))<div class="small mut">{{ __($field['description']) }}</div>@endif
                        </div>
                    @else
                        <div>
                            <label for="{{ $fid }}">{{ __($field['label']) }}@if(!empty($field['suffix'])) <span class="mut">({{ $field['suffix'] }})</span>@endif</label>
                            <input id="{{ $fid }}" type="{{ ($field['type'] ?? '') === 'number' ? 'number' : 'text' }}" name="settings[{{ $fname }}]" value="{{ old('settings.'.$fname, $fval) }}" @if(isset($field['min_value'])) min="{{ $field['min_value'] }}" @endif @if(isset($field['max_value'])) max="{{ $field['max_value'] }}" @endif @disabled(!empty($field['disabled']))>
                            @if(!empty($field['description']))<div class="small mut">{{ __($field['description']) }}</div>@endif
                        </div>
                    @endif
                @endforeach
            </div>
            <p class="mut small">{{ __('Docker image and startup command come from the egg on your panel. The node assigns a free IP:port automatically when a server is created.') }}</p>
        @elseif(($panelType ?? 'none') !== 'none')
            <p class="mut small">{{ __('Panel fields could not be loaded. Check Servers → credentials, then reload.') }}</p>
        @endif
    </div>

    <button class="btn" type="submit" style="padding:12px 34px">{{ __('Save product') }}</button>
</div>
<aside class="help">
    <h3>{{ __('Live panel dropdowns') }}</h3>
    <p>{{ __('Nest, egg and node come from your Pterodactyl panel as dropdowns. The egg defines the docker image and startup command; the node assigns a free port automatically at creation.') }}</p>
    <h3>{{ __('Upgrades') }}</h3>
    <p>{{ __('Plans sharing a server_type become upgrade targets; customers pay only the prorated difference.') }}</p>
    <h3>{{ __('Cycles') }}</h3>
    <p>{{ __('Leave a cycle empty to disable it for this plan. Setup fee applies to first orders only.') }}</p>
</aside>
</div>
</form>

<script>
// Switching server type re-renders the form with that driver's fields.
const typeSel = document.getElementById('server_type');
if (typeSel) {
    typeSel.addEventListener('change', function () {
        if (this.value !== this.dataset.current) {
            const url = new URL(window.location.href);
            url.searchParams.set('server_type', this.value);
            window.location.href = url.toString();
        }
    });
}

// Switching instance re-renders the driver's fields from that panel.
const instanceSel = document.getElementById('f-server_instance');
if (instanceSel) {
    instanceSel.addEventListener('change', function () {
        const url = new URL(window.location.href);
        url.searchParams.set('server_type', typeSel.value);
        if (this.value) { url.searchParams.set('server_instance_id', this.value); }
        else { url.searchParams.delete('server_instance_id'); }
        window.location.href = url.toString();
    });
}

// Nest changes reload the egg options from the panel.
const nestSel = document.getElementById('f-nest_id');
const eggSel = document.getElementById('f-egg_id');
if (nestSel && eggSel) {
    var loadingLabel = @js(__('Loading…'));
    var selectLabel = @js(__('— Select —'));
    var eggsUrl = @js(route('admin.products.eggs'));
    nestSel.addEventListener('change', function () {
        eggSel.innerHTML = '';
        var loadOpt = document.createElement('option');
        loadOpt.value = '';
        loadOpt.textContent = loadingLabel;
        eggSel.appendChild(loadOpt);
        if (!this.value) { eggSel.innerHTML = '<option value="">—</option>'; return; }
        var params = new URLSearchParams({ nest_id: this.value });
        if (instanceSel && instanceSel.value) { params.set('server_instance_id', instanceSel.value); }
        fetch(eggsUrl + '?' + params.toString())
            .then(r => r.json()).then(d => {
                eggSel.innerHTML = '';
                const none = document.createElement('option');
                none.value = '';
                none.textContent = selectLabel;
                eggSel.appendChild(none);
                (Array.isArray(d) ? d : []).forEach(function (egg) {
                    const o = document.createElement('option');
                    o.value = egg.id;
                    o.textContent = egg.name;
                    eggSel.appendChild(o);
                });
            }).catch(() => { eggSel.innerHTML = '<option value="">—</option>'; });
    });
}

// A filled port array replaces ranges/dedicated-IP deployment.
const portArrayInput = document.getElementById('f-port_array');
if (portArrayInput) {
    const togglePortDependents = function () {
        const off = portArrayInput.value.trim() !== '';
        ['f-port_range', 'f-dedicated_ip'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.disabled = off;
        });
    };
    portArrayInput.addEventListener('input', togglePortDependents);
    togglePortDependents();
}

// Image dropzone with instant preview.
(function () {
    var zone = document.getElementById('imgdrop');
    var input = document.getElementById('f-image');
    var preview = document.getElementById('imgdrop-preview');
    if (!zone || !input) return;
    zone.addEventListener('click', function () { input.click(); });
    ['dragenter', 'dragover'].forEach(function (ev) {
        zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.remove('over'); });
    });
    zone.addEventListener('drop', function (e) {
        if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; show(); }
    });
    input.addEventListener('change', show);
    function show() {
        var file = input.files[0];
        if (!file || !file.type.startsWith('image/')) return;
        var url = URL.createObjectURL(file);
        preview.innerHTML = '';
        var img = document.createElement('img');
        img.src = url;
        preview.appendChild(img);
        var tag = document.createElement('span');
        tag.className = 'imgdrop-tag new';
        tag.textContent = '{{ __('New — saved on submit') }}';
        preview.appendChild(tag);
    }
})();
</script>
@endsection
