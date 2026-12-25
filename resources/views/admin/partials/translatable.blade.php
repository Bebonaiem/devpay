{{--
  Translatable fields: only the DEFAULT language card is visible.
  "+ Add language" row below adds a new card for the chosen language.
  $name    : base input name, e.g. "trans" → trans[ar][name]
  $locales : [code => ['name' => ..., 'rtl' => ...]] enabled locales
  $extras  : [code => [...]] locales the admin can still add
  $values  : [locale => [field => value]]
  $fields  : [['key' => 'name', 'label' => 'Name', 'type' => 'text'|'textarea', 'required' => bool]]
  $default : default locale code (always visible, required marker, cannot be removed)
--}}
<div data-trans data-default="{{ $default }}">
    <div class="trans-cards">
        @foreach($locales as $code => $meta)
            @php($hasSaved = collect($fields)->contains(fn ($f) => trim((string) old("{$name}.{$code}.{$f['key']}", $values[$code][$f['key']] ?? '')) !== ''))
            <div class="card trans-card" data-locale="{{ $code }}" @if($code !== $default && ! $hasSaved) hidden @endif>
                <h2 style="display:flex;align-items:center;gap:8px">
                    {{ $meta['name'] }} <small class="mut mono">{{ $code }}</small>
                    @if($code === $default)<span class="badge">{{ __('default') }}</span>@endif
                    @if($code !== $default)
                        <button type="button" class="btn danger trans-remove" style="margin-inline-start:auto;padding:4px 12px;font-size:.78rem">{{ __('Remove') }}</button>
                    @endif
                </h2>
                @foreach($fields as $field)
                    @if(($field['type'] ?? 'text') === 'textarea')
                        <label for="f-{{ $name }}-{{ $code }}-{{ $field['key'] }}">{{ $field['label'] }}@if(!empty($field['required']) && $code === $default) * @endif</label>
                        <textarea id="f-{{ $name }}-{{ $code }}-{{ $field['key'] }}" name="{{ $name }}[{{ $code }}][{{ $field['key'] }}]" rows="2" @if(!empty($field['required']) && $code === $default) required @endif>{{ old("{$name}.{$code}.{$field['key']}", $values[$code][$field['key']] ?? '') }}</textarea>
                    @else
                        <label for="f-{{ $name }}-{{ $code }}-{{ $field['key'] }}">{{ $field['label'] }}@if(!empty($field['required']) && $code === $default) * @endif</label>
                        <input id="f-{{ $name }}-{{ $code }}-{{ $field['key'] }}" name="{{ $name }}[{{ $code }}][{{ $field['key'] }}]" value="{{ old("{$name}.{$code}.{$field['key']}", $values[$code][$field['key']] ?? '') }}" @if(!empty($field['required']) && $code === $default) required @endif>
                    @endif
                @endforeach
            </div>
        @endforeach
    </div>

    <div class="card trans-add-row" style="background:var(--bg1);border-style:dashed">
        <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
            <div style="flex:1;min-width:200px">
                <label for="trans-add-{{ $name }}">{{ __('Add another language') }}</label>
                <select id="trans-add-{{ $name }}" class="trans-add-select" style="margin:0">
                    @foreach($locales as $code => $meta)
                        @php($hasSavedOpt = collect($fields)->contains(fn ($f) => trim((string) old("{$name}.{$code}.{$f['key']}", $values[$code][$f['key']] ?? '')) !== ''))
                        @if($code !== $default && ! $hasSavedOpt)
                            <option value="{{ $code }}" data-kind="shown">{{ $meta['name'] }} ({{ $code }})</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <button type="button" class="btn secondary trans-add">+ {{ __('Add language') }}</button>
        </div>
    </div>

    <template class="trans-tpl">
        <div class="card trans-card" data-locale="__CODE__">
            <h2 style="display:flex;align-items:center;gap:8px">
                __NAME__ <small class="mut mono">__CODE__</small>
                <button type="button" class="btn danger trans-remove" style="margin-inline-start:auto;padding:4px 12px;font-size:.78rem">{{ __('Remove') }}</button>
            </h2>
            @foreach($fields as $field)
                @if(($field['type'] ?? 'text') === 'textarea')
                    <label for="f-{{ $name }}-__CODE__-{{ $field['key'] }}">{{ $field['label'] }}</label>
                    <textarea id="f-{{ $name }}-__CODE__-{{ $field['key'] }}" name="{{ $name }}[__CODE__][{{ $field['key'] }}]" rows="2"></textarea>
                @else
                    <label for="f-{{ $name }}-__CODE__-{{ $field['key'] }}">{{ $field['label'] }}</label>
                    <input id="f-{{ $name }}-__CODE__-{{ $field['key'] }}" name="{{ $name }}[__CODE__][{{ $field['key'] }}]" value="">
                @endif
            @endforeach
        </div>
    </template>
</div>
<script>
(function () {
    // Runs once per include; each pass initializes only new blocks.
    document.querySelectorAll('[data-trans]:not([data-init])').forEach(function (box) {
        box.setAttribute('data-init', '1');
        var list = box.querySelector('.trans-cards');
        var addSel = box.querySelector('.trans-add-select');
        var addBtn = box.querySelector('.trans-add');
        var addRow = box.querySelector('.trans-add-row');
        function syncAddRow() {
            if (addRow) addRow.style.display = (addSel && addSel.options.length) ? '' : 'none';
        }
        function bindRemove(scope) {
            scope.querySelectorAll('.trans-remove:not([data-bound])').forEach(function (btn) {
                btn.setAttribute('data-bound', '1');
                btn.addEventListener('click', function () {
                    var card = btn.closest('.trans-card');
                    var hasValues = Array.from(card.querySelectorAll('input, textarea'))
                        .some(function (el) { return el.value.trim() !== ''; });
                    if (hasValues && window.cfConfirm) {
                        window.cfConfirm(@js(__('Remove this language and its content?')), function () { doRemove(card); }, {danger: true});
                        return;
                    }
                    doRemove(card);
                });

                function doRemove(card) {
                    var code = card.dataset.locale;
                    var label = card.querySelector('h2').childNodes[0].textContent.trim() || code;
                    card.remove();
                    if (addSel) {
                        var opt = document.createElement('option');
                        opt.value = code; opt.textContent = label + ' (' + code + ')';
                        addSel.appendChild(opt);
                    }
                    syncAddRow();
                }
            });
        }
        bindRemove(box);
        if (addBtn && addSel) addBtn.addEventListener('click', function () {
            var code = addSel.value;
            if (!code) return;
            var existing = list.querySelector('.trans-card[data-locale="' + code + '"]');
            if (existing) {
                existing.hidden = false;
            } else {
                var name = addSel.options[addSel.selectedIndex].text.replace(/\s*\(.*\)$/, '');
                var tpl = box.querySelector('.trans-tpl').innerHTML
                    .split('__CODE__').join(code).split('__NAME__').join(name);
                var wrap = document.createElement('div');
                wrap.innerHTML = tpl;
                var card = wrap.firstElementChild;
                list.appendChild(card);
                bindRemove(card);
            }
            for (var i = 0; i < addSel.options.length; i++) {
                if (addSel.options[i].value === code) { addSel.remove(i); break; }
            }
            syncAddRow();
            var shown = list.querySelector('.trans-card[data-locale="' + code + '"]');
            if (shown) shown.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
        syncAddRow();
    });
})();
</script>
