@extends('admin.layout')
@section('title', $option->exists ? __('Edit option') : __('New option'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.config-options.index') }}">{{ __('Config options') }}</a> / {{ $option->exists ? $option->name() : __('New') }}</div>
        <h1>{{ $option->exists ? $option->name() : __('New option') }}</h1>
    </div>
    @if($option->exists)
        <div class="actions"><form class="inline" method="POST" action="{{ route('admin.config-options.destroy', $option) }}" data-confirm="{{ __('Delete?') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">{{ __('Delete') }}</button></form></div>
    @endif
</div>
<div class="card" style="max-width:720px">
<form method="POST" action="{{ $option->exists ? route('admin.config-options.update', $option) : route('admin.config-options.store') }}">
    @csrf @if($option->exists) @method('PUT') @endif
    @include('admin.partials.translatable', [
        'name' => 'trans',
        'locales' => $locales,
        'extras' => $extras,
        'default' => $defaultLocale,
        'values' => collect($locales)->mapWithKeys(fn ($meta, $code) => [
            $code => [
                'name' => old("trans.{$code}.name", $option->name[$code] ?? ''),
                'description' => old("trans.{$code}.description", $option->description[$code] ?? ''),
            ],
        ])->all(),
        'fields' => [
            ['key' => 'name', 'label' => __('Name'), 'type' => 'text', 'required' => true],
            ['key' => 'description', 'label' => __('Description'), 'type' => 'textarea'],
        ],
    ])
    <div class="grid3">
        <div><label for="opt-type">{{ __('Type') }}</label>
            <select name="type" id="opt-type">
                @foreach(['select' => __('Dropdown'), 'number' => __('Quantity'), 'checkbox' => __('Checkbox')] as $v => $label)
                    <option value="{{ $v }}" @selected(old('type', $option->type ?? 'select') === $v)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div><label for="f-sort">{{ __('Sort') }}</label><input id="f-sort" name="sort" type="number" min="0" value="{{ old('sort', $option->sort ?? 0) }}"></div>
        <div><label for="opt-products">{{ __('Products') }}</label>
            <select id="opt-products" name="product_ids[]" multiple size="5">
                @foreach($products as $p)
                    <option value="{{ $p->id }}" @selected(in_array((string) $p->id, old('product_ids', $attachedIds ?? []), true))>#{{ $p->id }} — {{ $p->name() }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div id="vals-select">
        <h2>{{ __('Choices (one per row)') }}</h2>
        <div id="choice-rows">
            @php $rows = old('choices', $option->type === 'select' ? ($option->values ?? []) : [['key' => '', 'label' => '', 'price' => '', 'setup' => '']]); @endphp
            @foreach($rows as $i => $row)
                <div class="grid3 choice-row" style="margin-bottom:8px">
                    <input name="choices[{{ $i }}][key]" placeholder="{{ __('key') }}" value="{{ $row['key'] ?? '' }}" aria-label="{{ __('key') }} {{ $i + 1 }}">
                    <input name="choices[{{ $i }}][label]" placeholder="{{ __('Label') }}" value="{{ $row['label'] ?? '' }}" aria-label="{{ __('Label') }} {{ $i + 1 }}">
                    <div style="display:flex;gap:6px">
                        <input name="choices[{{ $i }}][price]" type="number" step="0.01" min="0" placeholder="{{ __('Price') }}" value="{{ $row['price'] ?? '' }}" aria-label="{{ __('Price') }} {{ $i + 1 }}">
                        <input name="choices[{{ $i }}][setup]" type="number" step="0.01" min="0" placeholder="{{ __('Setup') }}" value="{{ $row['setup'] ?? '' }}" aria-label="{{ __('Setup') }} {{ $i + 1 }}">
                    </div>
                </div>
            @endforeach
        </div>
        <button type="button" class="btn secondary" id="choice-add">+ {{ __('Add choice') }}</button>
    </div>
    <div id="vals-number" hidden>
        <h2>{{ __('Per-unit pricing') }}</h2>
        <div class="grid3">
            <div><label for="f-num-min">{{ __('Min') }}</label><input id="f-num-min" name="num_min" type="number" min="0" value="{{ old('num_min', $option->values['min'] ?? 0) }}"></div>
            <div><label for="f-num-max">{{ __('Max (0 = unlimited)') }}</label><input id="f-num-max" name="num_max" type="number" min="0" value="{{ old('num_max', $option->values['max'] ?? 0) }}"></div>
            <div><label for="f-num-price">{{ __('Price per unit') }}</label><input id="f-num-price" name="num_price" type="number" step="0.01" min="0" value="{{ old('num_price', $option->values['price_per_unit'] ?? 0) }}"></div>
            <div><label for="f-num-setup">{{ __('Setup per unit') }}</label><input id="f-num-setup" name="num_setup" type="number" step="0.01" min="0" value="{{ old('num_setup', $option->values['setup_per_unit'] ?? 0) }}"></div>
        </div>
    </div>
    <div id="vals-checkbox" hidden>
        <h2>{{ __('Flat price when checked') }}</h2>
        <div class="grid2">
            <div><label for="f-check-price">{{ __('Price') }}</label><input id="f-check-price" name="check_price" type="number" step="0.01" min="0" value="{{ old('check_price', $option->values['price'] ?? 0) }}"></div>
            <div><label for="f-check-setup">{{ __('Setup') }}</label><input id="f-check-setup" name="check_setup" type="number" step="0.01" min="0" value="{{ old('check_setup', $option->values['setup'] ?? 0) }}"></div>
        </div>
    </div>
    <label><input type="checkbox" name="required" value="1" @checked(old('required', $option->required ?? false))> {{ __('Required') }}</label>
    <label><input type="checkbox" name="active" value="1" @checked(old('active', $option->active ?? true))> {{ __('Active') }}</label>
    <br><button class="btn" type="submit">{{ __('Save option') }}</button>
</form>
</div>
<script>
(function () {
    var type = document.getElementById('opt-type');
    function sync() {
        document.getElementById('vals-select').hidden = type.value !== 'select';
        document.getElementById('vals-number').hidden = type.value !== 'number';
        document.getElementById('vals-checkbox').hidden = type.value !== 'checkbox';
    }
    type.addEventListener('change', sync);
    sync();
    var idx = document.querySelectorAll('.choice-row').length;
    document.getElementById('choice-add').addEventListener('click', function () {
        var row = document.createElement('div');
        row.className = 'grid3 choice-row';
        row.style.marginBottom = '8px';
        row.innerHTML = '<input name="choices[' + idx + '][key]" placeholder=' + JSON.stringify(@js(__('key'))) + ' aria-label=' + JSON.stringify(@js(__('key')) + ' ' + (idx + 1)) + '><input name="choices[' + idx + '][label]" placeholder=' + JSON.stringify(@js(__('Label'))) + ' aria-label=' + JSON.stringify(@js(__('Label')) + ' ' + (idx + 1)) + '><div style="display:flex;gap:6px"><input name="choices[' + idx + '][price]" type="number" step="0.01" min="0" placeholder=' + JSON.stringify(@js(__('Price'))) + ' aria-label=' + JSON.stringify(@js(__('Price')) + ' ' + (idx + 1)) + '><input name="choices[' + idx + '][setup]" type="number" step="0.01" min="0" placeholder=' + JSON.stringify(@js(__('Setup'))) + ' aria-label=' + JSON.stringify(@js(__('Setup')) + ' ' + (idx + 1)) + '></div>';
        document.getElementById('choice-rows').appendChild(row);
        idx++;
    });
})();
</script>
@endsection
