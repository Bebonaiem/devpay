@extends('admin.layout')
@section('title', $product->exists ? 'Edit product' : 'New product')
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

    <div class="card">
        <h2>{{ __('Provisioning') }}</h2>
        <label for="server_type">{{ __('Server type') }}</label>
        <select name="server_type" id="server_type">
            <option value="none">{{ __('None (no provisioning)') }}</option>
            @foreach($serverTypes as $st)
                <option value="{{ $st['slug'] }}" @selected(old('server_type', $product->server_type) === $st['slug'])>{{ $st['name'] }}</option>
            @endforeach
        </select>
        <div id="panel-box">
            <p class="mut" id="panel-status" style="font-size:.82rem"></p>
            @php($saved = old('settings', $product->settings ?? []))
            <div class="grid2">
                <div>
                    <label for="f-nest">{{ __('Nest') }} <span class="mut">({{ __('from panel') }})</span></label>
                    <select name="settings[nest_id]" id="f-nest">
                        <option value="">— {{ __('Select') }} —</option>
                        @foreach(($panelOptions['nests'] ?? []) as $nest)
                            <option value="{{ $nest['id'] }}" @selected((string) ($saved['nest_id'] ?? '') === (string) $nest['id'])>{{ $nest['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="f-egg">{{ __('Egg') }} <span class="mut">({{ __('from panel') }})</span></label>
                    <select name="settings[egg_id]" id="f-egg" data-saved="{{ $saved['egg_id'] ?? '' }}">
                        <option value="">— {{ __('Select nest first') }} —</option>
                        @foreach(($panelOptions['eggs'] ?? []) as $egg)
                            <option value="{{ $egg['id'] }}" @selected((string) ($saved['egg_id'] ?? '') === (string) $egg['id'])>{{ $egg['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="f-node">{{ __('Node') }} <span class="mut">({{ __('from panel') }})</span></label>
                    <select name="settings[node_id]" id="f-node">
                        <option value="">— {{ __('Select') }} —</option>
                        @foreach(($panelOptions['nodes'] ?? []) as $node)
                            <option value="{{ $node['id'] }}" @selected((string) ($saved['node_id'] ?? '') === (string) $node['id'])>{{ $node['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="f-allocation">{{ __('Allocation') }} <span class="mut">({{ __('free IP:port on the node') }})</span></label>
                    <select name="settings[allocation_id]" id="f-allocation" data-saved="{{ $saved['allocation_id'] ?? '' }}">
                        <option value="">— {{ __('Select node first') }} —</option>
                        @if(! empty($saved['allocation_id']))
                            <option value="{{ $saved['allocation_id'] }}" selected>{{ $saved['allocation_id'] }} ({{ __('saved') }})</option>
                        @endif
                    </select>
                </div>
            </div>
            <div class="grid3">
                <div><label for="f-memory">{{ __('Memory MB') }}</label><input id="f-memory" name="settings[memory]" value="{{ old('settings.memory', $product->settings['memory'] ?? 1024) }}"></div>
                <div><label for="f-swap">{{ __('Swap MB') }}</label><input id="f-swap" name="settings[swap]" value="{{ old('settings.swap', $product->settings['swap'] ?? 0) }}"></div>
                <div><label for="f-disk">{{ __('Disk MB') }}</label><input id="f-disk" name="settings[disk]" value="{{ old('settings.disk', $product->settings['disk'] ?? 5120) }}"></div>
                <div><label for="f-cpu">{{ __('CPU %') }}</label><input id="f-cpu" name="settings[cpu]" value="{{ old('settings.cpu', $product->settings['cpu'] ?? 100) }}"></div>
                <div><label for="f-io">{{ __('IO') }}</label><input id="f-io" name="settings[io]" value="{{ old('settings.io', $product->settings['io'] ?? 500) }}"></div>
                <div><label for="f-databases">{{ __('Databases') }}</label><input id="f-databases" name="settings[databases]" value="{{ old('settings.databases', $product->settings['databases'] ?? 0) }}"></div>
                <div><label for="f-backups">{{ __('Backups') }}</label><input id="f-backups" name="settings[backups]" value="{{ old('settings.backups', $product->settings['backups'] ?? 0) }}"></div>
                <div><label for="f-extra-ports">{{ __('Extra ports') }}</label><input id="f-extra-ports" name="settings[allocations]" value="{{ old('settings.allocations', $product->settings['allocations'] ?? 0) }}"></div>
            </div>
            <label for="f-docker-image">{{ __('Docker image (override)') }}</label><input id="f-docker-image" name="settings[docker_image]" value="{{ old('settings.docker_image', $product->settings['docker_image'] ?? '') }}">
            <label for="f-startup">{{ __('Startup (override)') }}</label><input id="f-startup" name="settings[startup]" value="{{ old('settings.startup', $product->settings['startup'] ?? '') }}">
        </div>
    </div>

    <button class="btn" type="submit" style="padding:12px 34px">{{ __('Save product') }}</button>
</div>
<aside class="help">
    <h3>{{ __('Live panel dropdowns') }}</h3>
    <p>{{ __('Nest, egg, node and allocation all come from your Pterodactyl panel as dropdowns. Picking an egg auto-fills docker image + startup. Picking a node lists its free allocations.') }}</p>
    <h3>{{ __('Upgrades') }}</h3>
    <p>{{ __('Plans sharing a server_type become upgrade targets; customers pay only the prorated difference.') }}</p>
    <h3>{{ __('Cycles') }}</h3>
    <p>{{ __('Leave a cycle empty to disable it for this plan. Setup fee applies to first orders only.') }}</p>
</aside>
</div>
</form>

<script>
const typeSel = document.getElementById('server_type');
const panelBox = document.getElementById('panel-box');
const statusEl = document.getElementById('panel-status');
const nestSel = document.getElementById('f-nest');
const eggSel = document.getElementById('f-egg');
const nodeSel = document.getElementById('f-node');
const allocSel = document.getElementById('f-allocation');
const dockerInput = document.querySelector('input[name="settings[docker_image]"]');
const startupInput = document.querySelector('input[name="settings[startup]"]');
let eggCache = [];

function fill(sel, items, textFn, saved) {
    sel.innerHTML = '';
    const none = document.createElement('option');
    none.value = '';
    none.textContent = "{{ __('— Select —') }}";
    sel.appendChild(none);
    (items || []).forEach(function (it) {
        const o = document.createElement('option');
        o.value = it.id;
        o.textContent = textFn(it);
        if (String(it.id) === String(saved)) o.selected = true;
        sel.appendChild(o);
    });
}

function loadEggs(nestId, keep) {
    eggSel.innerHTML = '<option value="">' + "{{ __('Loading…') }}" + '</option>';
    if (!nestId) { eggSel.innerHTML = '<option value="">' + "{{ __('— Select nest first —') }}" + '</option>'; return; }
    fetch("{{ route('admin.products.eggs') }}?nest_id=" + nestId)
        .then(r => r.json()).then(d => {
            if (d.error) { statusEl.textContent = "{{ __('Eggs error:') }} " + d.error; eggSel.innerHTML = '<option value="">' + "{{ __('— Error —') }}" + '</option>'; return; }
            eggCache = d;
            fill(eggSel, d, e => e.id + ': ' + e.name, keep || eggSel.dataset.saved);
        }).catch(e => { statusEl.textContent = "{{ __('Eggs error:') }} " + e; });
}

function loadAllocations(nodeId, keep) {
    allocSel.innerHTML = '<option value="">' + "{{ __('Loading…') }}" + '</option>';
    if (!nodeId) { allocSel.innerHTML = '<option value="">' + "{{ __('— Select node first —') }}" + '</option>'; return; }
    fetch("{{ route('admin.products.allocations') }}?node_id=" + nodeId)
        .then(r => r.json()).then(d => {
            if (d.error) { statusEl.textContent = "{{ __('Allocations error:') }} " + d.error; allocSel.innerHTML = '<option value="">' + "{{ __('— Error —') }}" + '</option>'; return; }
            fill(allocSel, d, a => a.id + ': ' + a.label, keep || allocSel.dataset.saved);
        }).catch(e => { statusEl.textContent = "{{ __('Allocations error:') }} " + e; });
}

function refreshPanel() {
    const t = typeSel.value;
    panelBox.style.display = (t === 'none') ? 'none' : 'block';
    if (t === 'none') return;
    statusEl.textContent = "{{ __('Loading panel data…') }}";
    fetch("{{ url('admin/products/panel-options') }}/" + t)
        .then(r => r.json()).then(d => {
            if (d.error) { statusEl.textContent = "{{ __('Panel error:') }} " + d.error + " {{ __('— check Servers → Pterodactyl credentials.') }}"; return; }
            const keepNest = nestSel.value, keepNode = nodeSel.value;
            fill(nestSel, d.nests, n => n.id + ': ' + n.name, keepNest);
            fill(nodeSel, d.nodes, n => n.id + ': ' + n.name, keepNode);
            statusEl.textContent = d.nests.length + ' ' + "{{ __('nests') }}" + ' · ' + d.nodes.length + ' ' + "{{ __('nodes') }}" + ' · ' + "{{ __('live from panel ✓') }}";
            loadEggs(nestSel.value);
            loadAllocations(nodeSel.value);
        }).catch(e => { statusEl.textContent = "{{ __('Panel error:') }} " + e; });
}

nestSel.addEventListener('change', () => loadEggs(nestSel.value, ''));
nodeSel.addEventListener('change', () => loadAllocations(nodeSel.value, ''));
eggSel.addEventListener('change', function () {
    const egg = eggCache.find(e => String(e.id) === String(this.value));
    if (!egg) return;
    if (dockerInput && !dockerInput.value && egg.docker_image) dockerInput.value = egg.docker_image;
    if (startupInput && !startupInput.value && egg.startup) startupInput.value = egg.startup;
});
typeSel.addEventListener('change', refreshPanel);
refreshPanel();
if (nestSel.value) loadEggs(nestSel.value);
if (nodeSel.value) loadAllocations(nodeSel.value);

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
