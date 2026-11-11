<script>
(function () {
    // Dropdowns (language, currency, profile).
    document.querySelectorAll('.dd:not([data-init])').forEach(function (dd) {
        dd.setAttribute('data-init', '1');
        var btn = dd.querySelector('.dd-btn');
        var menu = dd.querySelector('.dd-menu');
        if (!btn || !menu) return;
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = menu.hidden;
            document.querySelectorAll('.dd').forEach(function (d) {
                var m = d.querySelector('.dd-menu');
                var b = d.querySelector('.dd-btn');
                if (m) m.hidden = true;
                if (b) b.setAttribute('aria-expanded', 'false');
            });
            if (open) { menu.hidden = false; btn.setAttribute('aria-expanded', 'true'); }
        });
    });
    var closeAll = function () {
        document.querySelectorAll('.dd').forEach(function (d) {
            var m = d.querySelector('.dd-menu');
            var b = d.querySelector('.dd-btn');
            if (m) m.hidden = true;
            if (b) b.setAttribute('aria-expanded', 'false');
        });
    };
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.dd')) closeAll();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAll();
    });
    // Mobile nav.
    var menuBtn = document.querySelector('.menu-btn');
    var nav = document.querySelector('.navlinks');
    if (menuBtn && nav) {
        menuBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = nav.classList.toggle('open');
            menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('.navlinks') && !e.target.closest('.menu-btn')) {
                nav.classList.remove('open');
                menuBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }
})();
</script>
<script>
(function () {
    var io = ('IntersectionObserver' in window) ? new IntersectionObserver(function (es) {
        es.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
    }, { threshold: 0.12 }) : null;
    document.querySelectorAll('[data-reveal]').forEach(function (el) { if (io) io.observe(el); else el.classList.add('in'); });
})();
</script>
