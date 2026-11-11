@extends('admin.layout')
@section('title', $option->exists ? __('Edit option') : __('New option'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs"><a href="{{ route('admin.config-options.index') }}">{{ __('Config options') }}</a> / {{ $option->exists ? $option->name() : __('New') }}</div>
        <h1>{{ $option->exists ? $option->name() : __('New option') }}</h1>
    </div>
    @if($option->exists)
        <div class="actions"><form class="inline" method="POST" action="{{ route('admin.config-options.destroy', $option) }}" onsubmit="return confirm('{{ __('Delete?') }}')">@csrf @method('DELETE')<button class="btn danger">{{ __('Delete') }}</button></form></div>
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
        'values' => [
            $defaultLocale => [
                'name' => old("trans.{$defaultLocale}.name", $option->name[$defaultLocale] ?? ''),
                'description' => old("trans.{$defaultLocale}.description", $option->description[$defaultLocale] ?? ''),
            ],
        ],
        'fields' => [
            ['key' => 'name', 'label' => __('Name'), 'type' => 'text', 'required' => true],
            ['key' => 'description', 'label' => __('Description'), 'type' => 'textarea'],
        ],
    ])
    <div class="grid3">
        <div><label>{{ __('Type') }}</label>
            <select name="type" id="opt-type">
                @foreach(['select' => __('Dropdown'), 'number' => __('Quantity'), 'checkbox' => __('Checkbox')] as $v => $label)
                    <option value="{{ $v }}" @selected(old('type', $option->type ?? 'select') === $v)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div><label>{{ __('Sort') }}</label><input name="sort" type="number" min="0" value="{{ old('sort', $option->sort ?? 0) }}"></div>
        <div><label>{{ __('Products') }}</label>
            <select name="product_ids[]" multiple size="5">
                @foreach($products as $p)
                    <option value="{{ $p->id }}" @selected(in_array((string) $p->id, old('product_ids', $attachedIds ?? []), true))>#{{ $p->id }} — {{ $p->name() }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div id="vals-select">
        <h3>{{ __('Choices (one per row)') }}</h3>
        <div id="choice-rows">
            @php $rows = old('choices', $option->type === 'select' ? ($option->values ?? []) : [['key' => '', 'label' => '', 'price' => '', 'setup' => '']]); @endphp
            @foreach($rows as $i => $row)
                <div class="grid3 choice-row" style="margin-bottom:8px">
                    <input name="choices[{{ $i }}][key]" placeholder="{{ __('key') }}" value="{{ $row['key'] ?? '' }}">
                    <input name="choices[{{ $i }}][label]" placeholder="{{ __('Label') }}" value="{{ $row['label'] ?? '' }}">
                    <div style="display:flex;gap:6px">
                        <input name="choices[{{ $i }}][price]" type="number" step="0.01" min="0" placeholder="{{ __('Price') }}" value="{{ $row['price'] ?? '' }}">
                        <input name="choices[{{ $i }}][setup]" type="number" step="0.01" min="0" placeholder="{{ __('Setup') }}" value="{{ $row['setup'] ?? '' }}">
                    </div>
                </div>
            @endforeach
        </div>
        <button type="button" class="btn secondary" id="choice-add">+ {{ __('Add choice') }}</button>
    </div>
    <div id="vals-number" hidden>
        <h3>{{ __('Per-unit pricing') }}</h3>
        <div class="grid3">
            <div><label>{{ __('Min') }}</label><input name="num_min" type="number" min="0" value="{{ old('num_min', $option->values['min'] ?? 0) }}"></div>
            <div><label>{{ __('Max (0 = unlimited)') }}</label><input name="num_max" type="number" min="0" value="{{ old('num_max', $option->values['max'] ?? 0) }}"></div>
            <div><label>{{ __('Price per unit') }}</label><input name="num_price" type="number" step="0.01" min="0" value="{{ old('num_price', $option->values['price_per_unit'] ?? 0) }}"></div>
            <div><label>{{ __('Setup per unit') }}</label><input name="num_setup" type="number" step="0.01" min="0" value="{{ old('num_setup', $option->values['setup_per_unit'] ?? 0) }}"></div>
        </div>
    </div>
    <div id="vals-checkbox" hidden>
        <h3>{{ __('Flat price when checked') }}</h3>
        <div class="grid2">
            <div><label>{{ __('Price') }}</label><input name="check_price" type="number" step="0.01" min="0" value="{{ old('check_price', $option->values['price'] ?? 0) }}"></div>
            <div><label>{{ __('Setup') }}</label><input name="check_setup" type="number" step="0.01" min="0" value="{{ old('check_setup', $option->values['setup'] ?? 0) }}"></div>
        </div>
    </div>
    <label><input type="checkbox" name="required" value="1" @checked(old('required', $option->required ?? false))> {{ __('Required') }}</label>
    <label><input type="checkbox" name="active" value="1" @checked(old('active', $option->active ?? true))> {{ __('Active') }}</label>
    <br><button class="btn">{{ __('Save option') }}</button>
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
        row.innerHTML = '<input name="choices[' + idx + '][key]" placeholder="{{ __('key') }}"><input name="choices[' + idx + '][label]" placeholder="{{ __('Label') }}"><div style="display:flex;gap:6px"><input name="choices[' + idx + '][price]" type="number" step="0.01" min="0" placeholder="{{ __('Price') }}"><input name="choices[' + idx + '][setup]" type="number" step="0.01" min="0" placeholder="{{ __('Setup') }}"></div>';
        document.getElementById('choice-rows').appendChild(row);
        idx++;
    });
})();
</script>
@endsection
