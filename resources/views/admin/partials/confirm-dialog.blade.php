{{--
    Unified confirmation dialog (admin). Same cf-* contract and JS as
    the storefront partial; only the close icon differs. Styles live
    in the admin layout (cf-* rules under the polish overrides).
--}}
<div class="cf-modal" id="confirmDialog" data-cf-default-title="{{ $cfTitle ?? __('Are you sure?') }}" hidden>
    <div class="cf-backdrop" data-cd-backdrop></div>
    <div class="cf-panel" role="alertdialog" aria-modal="true" aria-labelledby="cfTitle">
        <div class="cf-head">
            <h2 id="cfTitle" data-cf-title>{{ $cfTitle ?? __('Are you sure?') }}</h2>
            <button type="button" class="btn secondary iconbtn" data-cd-cancel aria-label="{{ __('Close') }}"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </div>
        <p class="cf-msg" data-cd-message></p>
        <div class="cf-actions">
            <button type="button" class="btn secondary" data-cd-cancel>{{ __('Cancel') }}</button>
            <button type="button" class="btn" data-cd-action>{{ __('Confirm') }}</button>
        </div>
    </div>
</div>
<script>
(function () {
    var dlg = document.getElementById('confirmDialog');
    if (!dlg || dlg.dataset.cfInit) return;
    dlg.dataset.cfInit = '1';

    var msgEl = dlg.querySelector('[data-cd-message]');
    var titleEl = dlg.querySelector('[data-cf-title]');
    var actionBtn = dlg.querySelector('[data-cd-action]');
    var pending = null;
    var lastTrigger = null;

    function openDialog(o) {
        msgEl.textContent = o.message || '';
        titleEl.textContent = o.title || dlg.dataset.cfDefaultTitle || 'Are you sure?';
        actionBtn.textContent = o.action || "{{ __('Confirm') }}";
        actionBtn.classList.toggle('danger', !!o.danger);
        pending = o.onConfirm || null;
        dlg.hidden = false;
        document.body.style.overflow = 'hidden';
        dlg.querySelector('[data-cd-cancel]').focus();
    }

    function close() {
        dlg.hidden = true;
        document.body.style.overflow = '';
        pending = null;
        if (lastTrigger) lastTrigger.focus();
    }

    window.cfConfirm = function (message, onConfirm, opts) {
        opts = opts || {};
        lastTrigger = document.activeElement;
        openDialog({message: message, title: opts.title, action: opts.action, danger: opts.danger, onConfirm: onConfirm});
    };

    document.querySelectorAll('[data-confirm-charge]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            lastTrigger = btn;
            var form = btn.closest('form');
            openDialog({
                message: btn.dataset.confirmMessage,
                title: btn.dataset.confirmTitle,
                action: btn.dataset.confirmAction,
                danger: btn.classList.contains('danger'),
                onConfirm: function () { if (form) form.requestSubmit(); }
            });
        });
    });

    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        if (el.tagName === 'FORM') return;
        el.addEventListener('click', function (e) {
            if (el.dataset.cfConfirmed === '1') return;
            e.preventDefault();
            lastTrigger = el;
            var form = el.closest('form');
            var inFormSubmit = form && el.type === 'submit';
            openDialog({
                message: el.dataset.confirm,
                title: el.dataset.confirmTitle,
                action: el.dataset.confirmAction,
                danger: el.classList.contains('danger'),
                onConfirm: function () {
                    if (inFormSubmit) {
                        form.requestSubmit();
                    } else if (el.tagName === 'A') {
                        window.location.href = el.href;
                    } else {
                        el.dataset.cfConfirmed = '1';
                        el.click();
                    }
                }
            });
        });
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm') || form.dataset.cfConfirmed) return;
        e.preventDefault();
        e.stopPropagation();
        lastTrigger = form.querySelector('button[type="submit"], button:not([type])');
        openDialog({
            message: form.dataset.confirm,
            title: form.dataset.confirmTitle,
            action: form.dataset.confirmAction,
            danger: !!form.querySelector('.btn.danger'),
            onConfirm: function () {
                form.dataset.cfConfirmed = '1';
                form.requestSubmit();
            }
        });
    }, true);

    dlg.querySelectorAll('[data-cd-cancel]').forEach(function (el) {
        el.addEventListener('click', close);
    });
    dlg.querySelector('[data-cd-backdrop]').addEventListener('click', close);
    actionBtn.addEventListener('click', function () {
        var cb = pending;
        close();
        if (cb) cb();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !dlg.hidden) {
            e.stopPropagation();
            close();
        }
    });
})();
</script>
