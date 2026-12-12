{{--
    Styled confirmation dialog for money-moving actions.
    Trigger: any [data-confirm-charge] button inside a form, with
    data-confirm-message (question text) and optional
    data-confirm-action (confirm button label, default "Confirm").
    Confirming submits the trigger's form; cancelling does nothing.
--}}
<div class="pm-modal" id="confirmDialog" hidden>
    <div class="pm-backdrop" data-cd-backdrop></div>
    <div class="pm-panel" role="alertdialog" aria-modal="true" aria-labelledby="cdTitle" style="width:min(420px,100%)">
        <div class="pm-head">
            <h2 id="cdTitle">{{ __('Confirm charge') }}</h2>
            <button type="button" class="btn ghost sm icon" data-cd-cancel aria-label="{{ __('Close') }}">@include('partials.icon', ['name' => 'x'])</button>
        </div>
        <p class="mut" data-cd-message style="margin:0 0 20px"></p>
        <div class="row-flex" style="justify-content:flex-end">
            <button type="button" class="btn ghost" data-cd-cancel>{{ __('Cancel') }}</button>
            <button type="button" class="btn" data-cd-action>{{ __('Charge now') }}</button>
        </div>
    </div>
</div>
<script>
(function () {
    var dlg = document.getElementById('confirmDialog');
    if (!dlg || dlg.dataset.cdInit) return;
    dlg.dataset.cdInit = '1';
    var pendingForm = null;
    var lastTrigger = null;

    function open(btn) {
        pendingForm = btn.closest('form');
        lastTrigger = btn;
        dlg.querySelector('[data-cd-message]').textContent = btn.dataset.confirmMessage || '';
        dlg.querySelector('[data-cd-action]').textContent = btn.dataset.confirmAction || "{{ __('Confirm') }}";
        dlg.hidden = false;
        document.body.style.overflow = 'hidden';
        dlg.querySelector('[data-cd-cancel]').focus();
    }

    function close() {
        dlg.hidden = true;
        document.body.style.overflow = '';
        pendingForm = null;
        if (lastTrigger) lastTrigger.focus();
    }

    document.querySelectorAll('[data-confirm-charge]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            open(btn);
        });
    });
    dlg.querySelectorAll('[data-cd-cancel]').forEach(function (el) {
        el.addEventListener('click', close);
    });
    dlg.querySelector('[data-cd-backdrop]').addEventListener('click', close);
    dlg.querySelector('[data-cd-action]').addEventListener('click', function () {
        var form = pendingForm;
        close();
        if (form) form.requestSubmit();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !dlg.hidden) {
            e.stopPropagation();
            close();
        }
    });
})();
</script>
