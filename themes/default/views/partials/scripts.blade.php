<script>
(function () {
    'use strict';

    /* ---------------------------------------------------------- dropdowns -- */
    var closeDds = function (scope) {
        (scope || document).querySelectorAll('.dd').forEach(function (d) {
            var m = d.querySelector('.dd-menu');
            var b = d.querySelector('.dd-btn');
            if (m) m.hidden = true;
            if (b) b.setAttribute('aria-expanded', 'false');
        });
    };

    document.querySelectorAll('.dd').forEach(function (dd) {
        var btn = dd.querySelector('.dd-btn');
        var menu = dd.querySelector('.dd-menu');
        if (!btn || !menu) return;

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var willOpen = menu.hidden;
            closeDds();
            if (willOpen) {
                menu.hidden = false;
                btn.setAttribute('aria-expanded', 'true');
                var first = menu.querySelector('a, button');
                if (first) first.focus({ preventScroll: true });
            }
        });

        dd.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeDds();
                btn.focus();
            }
        });
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.dd')) closeDds();
    });

    /* ------------------------------------------------------- mobile nav --- */
    var drawer = document.getElementById('mnav');
    var backdrop = document.querySelector('.mnav-backdrop');
    var openBtn = document.querySelector('[data-mnav-open]');
    var closeEls = document.querySelectorAll('[data-mnav-close]');

    var setDrawer = function (open) {
        if (!drawer) return;
        drawer.classList.toggle('open', open);
        drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        drawer.inert = !open;
        if (backdrop) {
            backdrop.classList.toggle('on', open);
            backdrop.hidden = !open;
        }
        if (openBtn) openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.style.overflow = open ? 'hidden' : '';
        if (open) {
            var first = drawer.querySelector('a, button');
            if (first) first.focus({ preventScroll: true });
        } else if (openBtn) {
            openBtn.blur();
        }
    };

    if (openBtn) openBtn.addEventListener('click', function () { setDrawer(true); });
    closeEls.forEach(function (el) { el.addEventListener('click', function () { setDrawer(false); }); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && drawer && drawer.classList.contains('open')) setDrawer(false);
    });

    /* ------------------------------------------------------------ toasts --- */
    document.querySelectorAll('[data-toast]').forEach(function (toast) {
        var timer = null;
        var dismiss = function () {
            if (toast.classList.contains('leaving')) return;
            toast.classList.add('leaving');
            setTimeout(function () {
                var wrap = toast.closest('.toasts');
                toast.remove();
                if (wrap && !wrap.children.length) wrap.remove();
            }, 200);
        };
        var close = toast.querySelector('[data-toast-close]');
        if (close) close.addEventListener('click', dismiss);
        var delay = parseInt(toast.dataset.autohide || '0', 10);
        if (delay > 0) {
            timer = setTimeout(dismiss, delay);
            toast.addEventListener('mouseenter', function () { clearTimeout(timer); });
        }
    });

    /* ---------------------------------------------------- password toggle -- */
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.pwToggle);
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-label', show ? "{{ __('Hide password') }}" : "{{ __('Show password') }}");
            btn.classList.toggle('on', show);
        });
    });

    /* -------------------------------------------------------- copy buttons -- */
    document.querySelectorAll('[data-copy], [data-copy-target]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var value = btn.dataset.copy;
            var target = btn.dataset.copyTarget;
            if (target) {
                var src = document.querySelector(target);
                value = src ? (src.value || src.textContent || '').trim() : '';
            }
            if (!value) return;
            var done = function () {
                var label = btn.querySelector('[data-copy-label]');
                var original = label ? label.textContent : null;
                btn.classList.add('copied');
                if (label) label.textContent = btn.dataset.copiedText || "{{ __('Copied') }}";
                setTimeout(function () {
                    btn.classList.remove('copied');
                    if (label && original !== null) label.textContent = original;
                }, 1800);
            };
            var fallback = function () {
                var ta = document.createElement('textarea');
                ta.value = value;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); done(); } catch (e) {}
                ta.remove();
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(done).catch(fallback);
            } else {
                fallback();
            }
        });
    });

    /* ------------------------------------------------------------- reveals -- */
    var els = document.querySelectorAll('[data-reveal]');
    var reveal = function (el) { el.classList.add('in'); };
    var io = ('IntersectionObserver' in window) ? new IntersectionObserver(function (es) {
        es.forEach(function (en) { if (en.isIntersecting) { reveal(en.target); io.unobserve(en.target); } });
    }, { threshold: 0.01, rootMargin: '0px 0px 80px 0px' }) : null;

    els.forEach(function (el) {
        var r = el.getBoundingClientRect();
        if (!io || r.top < window.innerHeight + 120) { reveal(el); }
        else { io.observe(el); }
    });
    setTimeout(function () { els.forEach(reveal); }, 600);

    /* ------------------------------------------------------------ loading -- */
    // [data-confirm] is handled by the styled confirm dialog partial.

    document.querySelectorAll('form[data-submit-loading]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type="submit"], button:not([type])');
            if (btn && !btn.disabled) {
                btn.classList.add('is-loading');
                btn.setAttribute('aria-busy', 'true');
                setTimeout(function () { btn.disabled = true; }, 0);
            }
        });
    });

    /* --------------------------------------------------------- sticky bar -- */
    document.querySelectorAll('[data-sticky-sentinel]').forEach(function (sentinel) {
        var bar = document.querySelector(sentinel.dataset.stickySentinel);
        if (!bar || !('IntersectionObserver' in window)) return;
        new IntersectionObserver(function (es) {
            bar.classList.toggle('show', !es[0].isIntersecting);
        }).observe(sentinel);
    });

    /* ------------------------------------------- cumulative file picker -- */
    /* Native file inputs replace the selection on every pick; this keeps an
       accumulator instead, so files can be added one by one and removed
       individually (chips with an ×) before submitting. */
    document.querySelectorAll('input.multi-file[type="file"]').forEach(function (input) {
        var wrap = input.closest('.field') || input.parentElement;
        var chipsBox = wrap ? wrap.querySelector('[data-file-chips]') : null;
        if (!chipsBox) return;
        var errBox = wrap ? wrap.querySelector('[data-file-error]') : null;
        var max = parseInt(input.dataset.maxFiles || '3', 10);
        var removeLabel = chipsBox.dataset.removeLabel || 'Remove';
        var files = [];

        function render() {
            chipsBox.innerHTML = '';
            files.forEach(function (f, i) {
                var chip = document.createElement('span');
                chip.className = 'file-chip';
                var name = document.createElement('span');
                name.className = 'file-chip-name';
                name.textContent = f.name;
                var size = document.createElement('span');
                size.className = 'file-chip-size';
                size.textContent = '(' + Math.max(1, Math.round(f.size / 1024)) + ' KB)';
                var x = document.createElement('button');
                x.type = 'button';
                x.className = 'file-chip-x';
                x.setAttribute('aria-label', removeLabel + ' ' + f.name);
                x.textContent = '×';
                x.addEventListener('click', function () {
                    files.splice(i, 1);
                    if (errBox) errBox.hidden = true;
                    render();
                });
                chip.appendChild(name);
                chip.appendChild(size);
                chip.appendChild(x);
                chipsBox.appendChild(chip);
            });
            var dt = new DataTransfer();
            files.forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
        }

        input.addEventListener('change', function () {
            var incoming = Array.prototype.slice.call(input.files || []);
            var rejected = false;
            incoming.forEach(function (f) {
                if (files.some(function (x) { return x.name === f.name && x.size === f.size; })) return;
                if (files.length >= max) { rejected = true; return; }
                files.push(f);
            });
            if (errBox) {
                errBox.hidden = !rejected;
                if (rejected) errBox.textContent = input.dataset.maxMessage || '';
            }
            render();
        });

        render();
    });
})();
</script>
