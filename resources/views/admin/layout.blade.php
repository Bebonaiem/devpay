<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::isRtl(app()->getLocale()) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ \App\Models\Setting::get('site.meta_description') ?: 'Devliopay admin panel' }}">
    <title>Devliopay Ops — @yield('title')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap">
    <style>
        :root {
          --bg0: #06080c; --bg1: #0a0e15;
          --panel: #0e141d; --panel2: #141b27; --panel3: #1a2231;
          --line: rgba(255,255,255,.07); --line2: rgba(255,255,255,.13);
          --txt: #eef1f7; --mut: #9aa4b8; --dim: #7c8598;
          --amb: #f5a524; --amb2: #ffcf5c; --amb-ink: #221303;
          --amb-glow: rgba(245,165,36,.35);
          --ok: #3ddc84; --bad: #f05662; --info: #4aa8ff; --vio: #a78bfa;
          --sans: "IBM Plex Sans Arabic", "Segoe UI", Tahoma, sans-serif;
          --mono: "IBM Plex Mono", ui-monospace, monospace;
          --r: 12px; --r-sm: 8px;
          --sh: 0 8px 28px rgba(0,0,0,.45);
          --tr: .18s ease;
        }
        * { box-sizing: border-box; }
        ::selection { background: rgba(245,165,36,.35); color: #fff; }
        html { scrollbar-color: #2b3547 var(--bg0); }
        ::-webkit-scrollbar { width: 10px; height: 10px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #232d40; border-radius: 8px; border: 2px solid var(--bg0); }
        ::-webkit-scrollbar-thumb:hover { background: #33405a; }
        .skip-link { position: absolute; left: 12px; top: -48px; z-index: 60; background: var(--amb); color: var(--amb-ink); padding: 9px 16px; border-radius: 8px; font-weight: 700; text-decoration: none; transition: top .15s ease; }
        .skip-link:focus-visible { top: 12px; outline: 2px solid #fff; outline-offset: 2px; }
        body {
          margin: 0; font-family: var(--sans); color: var(--txt); font-size: .92rem;
          display: flex; min-height: 100vh;
          background:
            radial-gradient(900px 320px at 85% -80px, rgba(245,165,36,.09), transparent 60%),
            radial-gradient(700px 300px at 10% 110%, rgba(74,168,255,.07), transparent 60%),
            var(--bg0);
        }
        body::before {
          content: ""; position: fixed; inset: 0; pointer-events: none; z-index: 0;
          background-image: radial-gradient(rgba(255,255,255,.05) 1px, transparent 1px);
          background-size: 26px 26px;
          mask-image: linear-gradient(180deg, #000 0%, transparent 70%);
          -webkit-mask-image: linear-gradient(180deg, #000 0%, transparent 70%);
        }
        a { color: var(--amb); }
        h1 { font-size: 1.55rem; margin: 0; letter-spacing: -.015em; font-weight: 700; }
        .mut { color: var(--mut); } .mono { font-family: var(--mono); font-variant-numeric: tabular-nums; }

        /* ---------- sidebar ---------- */
        #sidebar {
          width: 264px; flex-shrink: 0; z-index: 30;
          background: linear-gradient(180deg, rgba(20,27,39,.92), rgba(8,11,16,.96));
          backdrop-filter: blur(10px);
          border-inline-end: 1px solid var(--line);
          padding: 20px 14px 14px; position: sticky; top: 0; height: 100vh; overflow-y: auto;
          display: flex; flex-direction: column;
        }
        #sidebar .brand {
          color: #fff; font-weight: 700; font-size: 1.12rem; display: flex; align-items: center; gap: 10px;
          padding: 2px 8px 18px; text-decoration: none; letter-spacing: -.01em;
        }
        #sidebar .brand .mark {
          width: 36px; height: 36px; border-radius: 11px; flex-shrink: 0;
          background: linear-gradient(135deg, var(--amb2), var(--amb) 55%, #d97f00);
          display: flex; align-items: center; justify-content: center;
          box-shadow: 0 4px 16px var(--amb-glow);
        }
        #sidebar .brand small { display: block; font-size: .66rem; font-weight: 500; color: var(--dim); letter-spacing: .16em; text-transform: uppercase; }
        #sidebar .sec { font-size: .66rem; letter-spacing: .16em; text-transform: uppercase; color: var(--dim); padding: 16px 12px 7px; font-weight: 600; }
        #sidebar nav { display: flex; flex-direction: column; gap: 2px; }
        #sidebar a.lnk {
          display: flex; align-items: center; gap: 11px; color: var(--mut);
          padding: 8px 11px; border-radius: 10px; text-decoration: none; font-size: .88rem; font-weight: 500;
          border: 1px solid transparent; transition: background var(--tr), color var(--tr), border-color var(--tr), transform var(--tr);
        }
        #sidebar a.lnk:hover { background: rgba(255,255,255,.05); color: #fff; transform: translateX(2px); }
        [dir="rtl"] #sidebar a.lnk:hover { transform: translateX(-2px); }
        #sidebar a.lnk .ic-tile {
          width: 30px; height: 30px; border-radius: 9px; flex-shrink: 0;
          background: rgba(255,255,255,.045); border: 1px solid var(--line);
          display: flex; align-items: center; justify-content: center; color: var(--dim);
          transition: all var(--tr);
        }
        #sidebar a.lnk:hover .ic-tile { color: var(--amb2); border-color: rgba(245,165,36,.3); }
        #sidebar a.lnk.on {
          background: linear-gradient(135deg, rgba(245,165,36,.16), rgba(245,165,36,.05));
          border-color: rgba(245,165,36,.32); color: #ffd88a;
        }
        #sidebar a.lnk.on .ic-tile {
          background: linear-gradient(135deg, var(--amb2), var(--amb));
          border-color: transparent; color: var(--amb-ink);
          box-shadow: 0 3px 12px var(--amb-glow);
        }
        #sidebar .side-foot { margin-top: auto; padding-top: 14px; }
        .nav-badge { margin-inline-start: auto; background: var(--amb); color: var(--amb-ink); font-size: .68rem; font-weight: 800; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
        #sidebar .ver { text-align: center; font-size: .68rem; color: var(--dim); font-family: var(--mono); padding-top: 10px; }
        .ic { width: 16px; height: 16px; flex-shrink: 0; }
        .ic-tile .ic { width: 15px; height: 15px; }

        /* ---------- main column + topbar ---------- */
        .maincol { flex: 1; min-width: 0; display: flex; flex-direction: column; position: relative; z-index: 1; }
        .topbar {
          position: sticky; top: 0; z-index: 20;
          display: flex; align-items: center; gap: 12px;
          padding: 12px 30px;
          background: rgba(6,8,12,.78); backdrop-filter: blur(12px);
          border-bottom: 1px solid var(--line);
        }
        .envpill {
          display: inline-flex; align-items: center; gap: 8px; font-size: .74rem; font-family: var(--mono);
          color: var(--mut); background: rgba(255,255,255,.04); border: 1px solid var(--line);
          padding: 5px 13px; border-radius: 999px;
        }
        .envpill .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--ok); box-shadow: 0 0 8px var(--ok); animation: pulse 2.2s infinite; }
        @keyframes pulse { 0%,100% { opacity: 1; } 50% { opacity: .45; } }
        .topbar .sp { flex: 1; }
        .topbtn {
          display: inline-flex; align-items: center; gap: 8px; font-size: .82rem; font-weight: 600;
          color: var(--mut); text-decoration: none; padding: 7px 13px; border-radius: 9px;
          border: 1px solid var(--line); background: rgba(255,255,255,.03); transition: all var(--tr);
        }
        .topbtn:hover { color: #fff; border-color: var(--line2); background: rgba(255,255,255,.06); }
        .userchip {
          display: inline-flex; align-items: center; gap: 9px; font-size: .83rem; font-weight: 600;
          padding: 5px 12px 5px 5px; border-radius: 999px; border: 1px solid var(--line);
          background: rgba(255,255,255,.03);
        }
        [dir="rtl"] .userchip { padding: 5px 5px 5px 12px; }
        .avatar {
          width: 28px; height: 28px; border-radius: 50%; flex-shrink: 0;
          background: linear-gradient(135deg, var(--amb2), #d97f00); color: var(--amb-ink);
          display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: .8rem;
        }
        .iconbtn {
          display: inline-flex; align-items: center; justify-content: center;
          width: 34px; height: 34px; border-radius: 9px; cursor: pointer;
          background: rgba(255,255,255,.03); border: 1px solid var(--line); color: var(--mut);
          transition: all var(--tr); font-family: var(--sans);
        }
        .iconbtn:hover { color: var(--bad); border-color: rgba(240,86,98,.5); background: rgba(240,86,98,.08); }
        .navtoggle { display: none; }
        main { flex: 1; padding: 28px 30px 96px; min-width: 0; animation: rise .35s ease; }
        @keyframes rise { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }

        /* ---------- page header ---------- */
        .phead { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin-bottom: 22px; flex-wrap: wrap; }
        .phead .crumbs { font-size: .74rem; color: var(--mut); margin-bottom: 7px; font-family: var(--mono); }
        .phead .crumbs a { color: var(--mut); text-decoration: none; } .phead .crumbs a:hover { color: var(--amb); }
        .phead .sub { color: var(--mut); font-size: .9rem; margin: 6px 0 0; max-width: 60ch; }
        .phead .actions { display: flex; gap: 10px; flex-wrap: wrap; }

        /* ---------- KPI cards ---------- */
        .kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(195px, 1fr)); gap: 13px; margin-bottom: 20px; }
        .kpi {
          background: linear-gradient(180deg, var(--panel2), var(--panel));
          border: 1px solid var(--line); border-radius: var(--r); padding: 17px 19px;
          position: relative; overflow: hidden; transition: transform var(--tr), border-color var(--tr), box-shadow var(--tr);
        }
        .kpi:hover { transform: translateY(-3px); border-color: var(--line2); box-shadow: var(--sh); }
        .kpi::before { content: ""; position: absolute; inset-inline-start: 0; top: 0; bottom: 0; width: 3px; background: var(--dim); opacity: .55; }
        .kpi::after {
          content: ""; position: absolute; inset-inline-end: -34px; top: -34px; width: 110px; height: 110px; border-radius: 50%;
          background: radial-gradient(circle, rgba(255,255,255,.06), transparent 70%); pointer-events: none;
        }
        .kpi.ok::before { background: var(--ok); opacity: 1; box-shadow: 0 0 12px rgba(61,220,132,.6); }
        .kpi.warn::before { background: var(--amb); opacity: 1; box-shadow: 0 0 12px var(--amb-glow); }
        .kpi.bad::before { background: var(--bad); opacity: 1; box-shadow: 0 0 12px rgba(240,86,98,.6); }
        .kpi.brand::before { background: linear-gradient(180deg, var(--amb2), var(--amb)); opacity: 1; box-shadow: 0 0 12px var(--amb-glow); }
        .kpi .lbl { font-size: .7rem; letter-spacing: .11em; text-transform: uppercase; color: var(--dim); font-weight: 600; }
        .kpi .val { font-size: 1.7rem; font-weight: 600; color: #fff; font-family: var(--mono); margin-top: 3px; letter-spacing: -.02em; }
        .kpi.brand .val { background: linear-gradient(135deg, #fff, var(--amb2)); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .kpi .hint { font-size: .78rem; color: var(--mut); margin-top: 3px; }

        /* ---------- cards + tables ---------- */
        .card {
          background: linear-gradient(180deg, rgba(255,255,255,.028), rgba(255,255,255,.012));
          background-color: var(--panel);
          border: 1px solid var(--line); border-radius: var(--r); padding: 22px; margin: 0 0 20px;
          box-shadow: 0 2px 14px rgba(0,0,0,.25);
        }
        .card h2, .card h3 { margin: 0 0 15px; font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 9px; }
        .card h2::before, .card h3::before { content: ""; width: 4px; height: 17px; border-radius: 3px; background: linear-gradient(180deg, var(--amb2), var(--amb)); box-shadow: 0 0 8px var(--amb-glow); }
        .card.flat { padding: 0; overflow-x: auto; }
        .card.flat h2, .card.flat h3 { padding: 20px 22px 0; }
        table { width: 100%; border-collapse: collapse; min-width: 620px; }
        .card.flat table { min-width: 620px; }
        th, td { padding: 12px 16px; border-bottom: 1px solid var(--line); text-align: start; font-size: .87rem; }
        th {
          font-size: .66rem; letter-spacing: .11em; text-transform: uppercase; color: var(--dim); font-weight: 600;
          background: rgba(255,255,255,.02); position: sticky; top: 0; white-space: nowrap;
        }
        tbody tr { transition: background var(--tr); }
        tbody tr:hover td { background: rgba(245,165,36,.045); }
        tbody tr:last-child td { border-bottom: 0; }
        td.rowlink a { color: var(--txt); font-weight: 600; text-decoration: none; } td.rowlink a:hover { color: var(--amb); }

        /* ---------- toolbar ---------- */
        .toolbar { display: flex; gap: 10px; align-items: center; margin-bottom: 15px; flex-wrap: wrap; }
        .toolbar .search { display: flex; gap: 8px; flex: 1; min-width: 220px; max-width: 430px; }
        .toolbar .search input { margin: 0; }
        .toolbar .count { color: var(--dim); font-size: .8rem; font-family: var(--mono); }

        /* ---------- status pills ---------- */
        .badge {
          display: inline-flex; align-items: center; gap: 7px; padding: 3px 12px; border-radius: 999px;
          font-size: .73rem; border: 1px solid var(--line2); color: var(--mut); font-family: var(--mono);
          white-space: nowrap; background: rgba(255,255,255,.02);
        }
        .badge::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: var(--dim); flex-shrink: 0; }
        .badge.paid, .badge.active, .badge.credited { color: #7dedab; border-color: rgba(61,220,132,.45); background: rgba(61,220,132,.07); }
        .badge.paid::before, .badge.active::before, .badge.credited::before { background: var(--ok); box-shadow: 0 0 7px var(--ok); animation: pulse 2.2s infinite; }
        .badge.pending, .badge.suspended, .badge.open { color: #ffd88a; border-color: rgba(245,165,36,.5); background: rgba(245,165,36,.07); }
        .badge.pending::before, .badge.suspended::before, .badge.open::before { background: var(--amb); box-shadow: 0 0 7px var(--amb); animation: pulse 2.2s infinite; }
        .badge.overdue, .badge.cancelled, .badge.terminated, .badge.refunded, .badge.closed { color: #ff9aa2; border-color: rgba(240,86,98,.5); background: rgba(240,86,98,.07); }
        .badge.overdue::before, .badge.cancelled::before, .badge.terminated::before, .badge.refunded::before, .badge.closed::before { background: var(--bad); box-shadow: 0 0 7px var(--bad); }
        .badge.answered { color: #9cc8ff; border-color: rgba(74,168,255,.5); background: rgba(74,168,255,.07); }
        .badge.answered::before { background: var(--info); box-shadow: 0 0 7px var(--info); }

        /* ---------- detail grid ---------- */
        .def { display: grid; grid-template-columns: repeat(auto-fill, minmax(225px, 1fr)); gap: 1px; background: var(--line); border: 1px solid var(--line); border-radius: var(--r); overflow: hidden; margin-bottom: 20px; }
        .def > div { background: var(--panel); padding: 15px 19px; transition: background var(--tr); }
        .def > div:hover { background: var(--panel2); }
        .def dt { font-size: .68rem; letter-spacing: .11em; text-transform: uppercase; color: var(--dim); margin-bottom: 5px; font-weight: 600; }
        .def dd { margin: 0; font-weight: 600; font-size: .95rem; }

        /* ---------- forms ---------- */
        .split { display: grid; grid-template-columns: minmax(0, 1fr) 310px; gap: 20px; align-items: start; }
        .help { background: rgba(255,255,255,.02); border: 1px dashed var(--line2); border-radius: var(--r); padding: 17px 19px; font-size: .84rem; color: var(--mut); position: sticky; top: 92px; z-index: 1; max-height: calc(100dvh - 112px); overflow-y: auto; }
        .help h3 { margin: 0 0 9px; color: var(--txt); font-size: .86rem; }
        .help code { display: block; margin: 7px 0; word-break: break-all; }
        .actionbar { display: flex; gap: 10px; flex-wrap: wrap; margin: 0 0 20px; }
        .empty { text-align: center; padding: 48px 22px; color: var(--dim); }
        .empty .big { font-size: 2.2rem; margin-bottom: 9px; filter: grayscale(.3); }
        /* consistent SVG icons (replace color emoji) */
        .eico { display: inline-flex; align-items: center; justify-content: center; vertical-align: -2px; color: var(--amb); }
        .eico svg { width: 1.05em; height: 1.05em; }
        .eico-lg {
          width: 58px; height: 58px; border-radius: 17px;
          background: linear-gradient(135deg, rgba(245,165,36,.2), rgba(245,165,36,.05));
          border: 1px solid rgba(245,165,36,.38); color: #ffcf5c;
          box-shadow: 0 5px 20px rgba(245,165,36,.2), inset 0 1px 0 rgba(255,255,255,.08);
        }
        .eico-lg svg { width: 27px; height: 27px; }
        .empty .eico-lg { margin-bottom: 12px; }
        /* rating stars row */
        .stars { display: inline-flex; gap: 3px; color: var(--amb); vertical-align: middle; }
        .stars .eico svg { width: 14px; height: 14px; }
        .imgdrop-empty .eico-lg { width: 64px; height: 64px; border-radius: 18px; }
        .imgdrop-empty .eico-lg svg { width: 30px; height: 30px; }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; }
        .ext { display: flex; gap: 15px; align-items: center; padding: 17px 2px; border-bottom: 1px solid var(--line); transition: background var(--tr); border-radius: var(--r-sm); }
        .ext:hover { background: rgba(255,255,255,.02); }
        .ext:last-child { border-bottom: 0; }
        .ext .logo {
          width: 47px; height: 47px; border-radius: 13px; flex-shrink: 0;
          background: linear-gradient(135deg, var(--panel3), var(--panel2));
          border: 1px solid var(--line2);
          display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1.25rem; color: var(--amb);
        }
        .ext .grow { flex: 1; min-width: 0; } .ext .grow b { display: block; } .ext .grow small { color: var(--dim); }

        /* ---------- buttons ---------- */
        .btn {
          display: inline-flex; align-items: center; justify-content: center; gap: 7px;
          background: linear-gradient(135deg, var(--amb2), var(--amb) 60%, #dd8f00);
          color: var(--amb-ink); padding: 9px 17px; border-radius: 9px; border: 0; cursor: pointer;
          text-decoration: none; font-size: .85rem; font-weight: 700; font-family: var(--sans);
          box-shadow: 0 3px 14px rgba(245,165,36,.28);
          transition: transform var(--tr), box-shadow var(--tr), filter var(--tr);
        }
        .btn:hover { filter: brightness(1.07); transform: translateY(-1px); box-shadow: 0 6px 20px rgba(245,165,36,.36); }
        .btn:active { transform: translateY(0); }
        .btn.secondary { background: rgba(255,255,255,.05); color: var(--txt); border: 1px solid var(--line2); box-shadow: none; }
        .btn.secondary:hover { background: rgba(255,255,255,.09); border-color: rgba(255,255,255,.22); box-shadow: none; }
        .btn.danger { background: rgba(240,86,98,.08); color: #ff9aa2; border: 1px solid rgba(240,86,98,.5); box-shadow: none; }
        .btn.danger:hover { background: rgba(240,86,98,.16); box-shadow: none; }
        .btn.ok { background: rgba(61,220,132,.08); color: #7dedab; border: 1px solid rgba(61,220,132,.5); box-shadow: none; }
        .btn.ok:hover { background: rgba(61,220,132,.16); box-shadow: none; }
        a:not(.btn):not(.lnk):not(.pg):not(.topbtn):not(.brand):not(.rowlink a):not(.crumbs a) { transition: color var(--tr); }
        td a:not(.btn), .card a:not(.btn) { font-weight: 600; }

        /* ---------- inputs ---------- */
        input, select, textarea {
          width: 100%; padding: 10px 13px; border-radius: 9px;
          border: 1px solid var(--line2); background: rgba(0,0,0,.32); color: var(--txt);
          margin: 5px 0 11px; font-family: var(--sans); font-size: .88rem;
          transition: border-color var(--tr), box-shadow var(--tr), background var(--tr);
        }
        input:hover, select:hover, textarea:hover { border-color: rgba(255,255,255,.22); }
        input:focus, select:focus, textarea:focus { outline: none; border-color: var(--amb); box-shadow: 0 0 0 3px rgba(245,165,36,.18); background: rgba(0,0,0,.45); }
        select option { background: var(--panel2); color: var(--txt); }
        select[multiple] option:checked { background: var(--amb) linear-gradient(0deg, var(--amb) 0%, var(--amb) 100%); color: var(--amb-ink); font-weight: 700; }
        input[type="checkbox"], input[type="radio"] { width: 22px; height: 22px; margin: 0; padding: 0; flex-shrink: 0; appearance: none; -webkit-appearance: none; position: relative; cursor: pointer; background: rgba(0,0,0,.35); border: 1.5px solid var(--line2); vertical-align: middle; transition: border-color var(--tr), background var(--tr), box-shadow var(--tr), transform .1s ease; }
        input[type="checkbox"] { border-radius: 7px; }
        input[type="radio"] { border-radius: 50%; }
        input[type="checkbox"]:hover, input[type="radio"]:hover { border-color: rgba(255,255,255,.25); }
        input[type="checkbox"]:active, input[type="radio"]:active { transform: scale(.92); }
        input[type="checkbox"]:checked { background: linear-gradient(180deg, #ffc95c, var(--amb)); border-color: var(--amb); box-shadow: 0 4px 14px rgba(245,165,36,.4); }
        input[type="checkbox"]:checked::after { content: ""; position: absolute; left: 50%; top: 50%; width: 6px; height: 11px; border: solid #241503; border-width: 0 2.5px 2.5px 0; transform: translate(-50%,-58%) rotate(45deg); }
        input[type="radio"]:checked { border-color: var(--amb); border-width: 2px; }
        input[type="radio"]:checked::after { content: ""; position: absolute; left: 50%; top: 50%; width: 9px; height: 9px; border-radius: 50%; background: var(--amb); transform: translate(-50%,-50%); }
        input[type="checkbox"]:focus-visible, input[type="radio"]:focus-visible { outline: 2px solid var(--amb); outline-offset: 3px; box-shadow: none; }
        input[type="checkbox"]:disabled, input[type="radio"]:disabled { opacity: .45; cursor: not-allowed; }
        label:has(> input[type="checkbox"]), label:has(> input[type="radio"]) { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font-size: .88rem; color: var(--txt); font-weight: 600; margin: 8px 0 12px; }
        label { display: block; font-size: .82rem; color: var(--mut); font-weight: 500; }
        :focus-visible { outline: 2px solid var(--amb); outline-offset: 2px; }

        /* ---------- alerts ---------- */
        .alert {
          padding: 12px 16px; border-radius: var(--r-sm); margin: 0 0 16px; font-size: .87rem;
          display: flex; align-items: center; gap: 10px;
          animation: slidein .3s ease;
        }
        @keyframes slidein { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
        .alert::before { content: ""; width: 9px; height: 9px; border-radius: 50%; flex-shrink: 0; background: currentColor; box-shadow: 0 0 8px currentColor; }
        .alert.success { background: rgba(61,220,132,.09); border: 1px solid rgba(61,220,132,.4); color: #8aefb6; }

        /* ---------- misc ---------- */
        .stats { display: grid; grid-template-columns: repeat(auto-fill, minmax(175px, 1fr)); gap: 13px; }
        .stat { background: var(--panel); border: 1px solid var(--line); border-radius: var(--r); padding: 17px; font-size: .82rem; color: var(--mut); transition: transform var(--tr), border-color var(--tr); }
        .stat:hover { transform: translateY(-2px); border-color: var(--line2); }
        .stat b { font-size: 1.55rem; display: block; color: #fff; font-family: var(--mono); margin-top: 2px; }
        form.inline { display: inline; }
        code { font-family: var(--mono); background: rgba(0,0,0,.4); border: 1px solid var(--line2); padding: 2px 9px; border-radius: 6px; font-size: .8em; }
        .pager { display: flex; gap: 8px; align-items: center; margin: 20px 0; flex-wrap: wrap; }
        .pg { min-width: 37px; height: 37px; padding: 0 13px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--line2); border-radius: 9px; color: var(--txt); font-family: var(--mono); font-size: .85rem; text-decoration: none; background: rgba(255,255,255,.02); transition: all var(--tr); }
        a.pg:hover { border-color: var(--amb); color: var(--amb); transform: translateY(-1px); }
        .pg.cur { background: linear-gradient(135deg, var(--amb2), var(--amb)); border-color: transparent; color: var(--amb-ink); font-weight: 700; box-shadow: 0 3px 12px var(--amb-glow); }
        .pg.disabled { opacity: .35; }
        .pg.dots { border: 0; background: none; }
        /* image dropzone */
        .imgdrop { display: flex; gap: 16px; align-items: center; border: 1.5px dashed var(--line2); border-radius: var(--r); padding: 17px; cursor: pointer; transition: border-color var(--tr), background var(--tr); margin-bottom: 12px; background: rgba(255,255,255,.015); }
        .imgdrop:hover, .imgdrop.over { border-color: var(--amb); background: rgba(245,165,36,.06); }
        .imgdrop-preview { position: relative; width: 190px; height: 106px; flex-shrink: 0; border-radius: 9px; overflow: hidden; background: rgba(0,0,0,.4); border: 1px solid var(--line2); display: flex; align-items: center; justify-content: center; }
        .imgdrop-preview img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .imgdrop-empty { font-size: 2rem; opacity: .5; }
        .imgdrop-tag { position: absolute; bottom: 6px; inset-inline-start: 6px; font-size: .68rem; background: rgba(0,0,0,.68); color: #fff; padding: 2px 10px; border-radius: 999px; }
        .imgdrop-tag.new { background: linear-gradient(135deg, var(--amb2), var(--amb)); color: var(--amb-ink); font-weight: 700; }
        .imgdrop-body b { display: block; margin-bottom: 2px; }
        .scrim { display: none; }
        @media (max-width: 1100px) {
          .split { grid-template-columns: 1fr; }
          .help { position: static; }
          .grid2 { grid-template-columns: 1fr; }
        }
        @media (max-width: 860px) {
          html, body { overflow-x: clip; }
          body { flex-direction: column; }
          #sidebar {
            position: fixed; inset-inline-start: 0; top: 0; bottom: 0; height: 100dvh;
            transform: translateX(-105%); transition: transform .25s ease;
            width: 274px; box-shadow: var(--sh);
          }
          [dir="rtl"] #sidebar { transform: translateX(105%); }
          body.nav-open #sidebar { transform: none; }
          body.nav-open .scrim { display: block; position: fixed; inset: 0; z-index: 25; background: rgba(0,0,0,.6); backdrop-filter: blur(2px); }
          .navtoggle { display: inline-flex; }
          main { padding: 18px 15px 60px; }
          .topbar { padding: 11px 15px; }
          .grid3 { grid-template-columns: 1fr; }
          .userchip span.uname { display: none; }
          .phead h1, h1 { font-size: 1.3rem; }
        }
        @media (max-width: 640px) {
          .topbar { gap: 8px; }
          .envpill { display: none; }
        }
        @media (prefers-reduced-motion: reduce) {
          *, *::before, *::after { animation: none !important; transition: none !important; }
          main { animation: none; }
        }
        /* flat mode: no glow (kept: neutral depth shadows + focus rings) */
        body { background: var(--bg0); }
        #sidebar .brand .mark, #sidebar a.lnk.on .ic-tile { box-shadow: none; }
        .envpill .dot,
        .badge.paid::before, .badge.active::before, .badge.credited::before,
        .badge.pending::before, .badge.suspended::before, .badge.open::before,
        .badge.overdue::before, .badge.cancelled::before, .badge.terminated::before,
        .badge.answered::before { box-shadow: none; }
        .kpi::after { display: none; }
        .kpi.ok::before, .kpi.warn::before, .kpi.bad::before, .kpi.brand::before { box-shadow: none; }
        .card h2::before, .card h3::before { box-shadow: none; }
        .eico-lg { box-shadow: none; }
        .btn, .btn:hover { box-shadow: none; }
        input:focus, select:focus, textarea:focus {
          box-shadow: none;
          outline: 2px solid rgba(245, 165, 36, 0.55);
          outline-offset: 1px;
        }
        input[type="checkbox"]:checked { box-shadow: none; }
        .alert::before { box-shadow: none; }
        .pg.cur { box-shadow: none; }
        /* polish: elevated depth (overrides the flat-mode removals) */
        body {
          background:
            radial-gradient(1000px 420px at 88% -80px, rgba(245,165,36,.10), transparent 60%),
            radial-gradient(800px 380px at 8% 112%, rgba(74,168,255,.07), transparent 60%),
            var(--bg0);
        }
        #sidebar { box-shadow: 16px 0 44px rgba(0,0,0,.35); }
        #sidebar .brand .mark { box-shadow: 0 6px 20px var(--amb-glow), inset 0 1px 0 rgba(255,255,255,.35); }
        #sidebar a.lnk.on { box-shadow: 0 8px 22px rgba(245,165,36,.16); }
        #sidebar a.lnk.on .ic-tile { box-shadow: 0 4px 14px var(--amb-glow); }
        .topbar { box-shadow: 0 10px 30px rgba(0,0,0,.35), inset 0 -1px 0 rgba(245,165,36,.14); }
        .card {
          background: linear-gradient(165deg, var(--panel3), var(--panel2) 45%, var(--panel));
          border-color: rgba(255,255,255,.1);
          box-shadow: 0 14px 36px rgba(0,0,0,.38), inset 0 1px 0 rgba(255,255,255,.05);
          transition: border-color var(--tr), box-shadow var(--tr);
        }
        .card:hover {
          border-color: rgba(245,165,36,.28);
          box-shadow: 0 20px 44px rgba(0,0,0,.45), inset 0 1px 0 rgba(255,255,255,.06);
        }
        .card h2::before, .card h3::before { box-shadow: 0 0 10px var(--amb-glow); }
        .eico-lg { box-shadow: 0 6px 22px rgba(245,165,36,.18), inset 0 1px 0 rgba(255,255,255,.08); }
        .envpill .dot { box-shadow: 0 0 8px var(--ok); }
        .badge.paid::before, .badge.active::before, .badge.credited::before { box-shadow: 0 0 7px var(--ok); }
        .badge.pending::before, .badge.suspended::before, .badge.open::before { box-shadow: 0 0 7px var(--amb); }
        .badge.overdue::before, .badge.cancelled::before, .badge.terminated::before,
        .badge.refunded::before, .badge.closed::before { box-shadow: 0 0 7px var(--bad); }
        .badge.answered::before { box-shadow: 0 0 7px var(--info); }
        .btn {
          box-shadow: 0 8px 22px rgba(245,165,36,.28), inset 0 -2px 0 rgba(0,0,0,.2), inset 0 1px 0 rgba(255,255,255,.35);
        }
        .btn:hover {
          box-shadow: 0 12px 28px rgba(245,165,36,.36), inset 0 -2px 0 rgba(0,0,0,.2), inset 0 1px 0 rgba(255,255,255,.35);
        }
        .btn.secondary, .btn.danger, .btn.ok,
        .btn.secondary:hover, .btn.danger:hover, .btn.ok:hover { box-shadow: none; }
        .pg.cur { box-shadow: 0 6px 16px rgba(245,165,36,.3); }
        input:focus, select:focus, textarea:focus {
          outline: none; border-color: var(--amb);
          box-shadow: 0 0 0 3px rgba(245,165,36,.18);
        }
        th { background: rgba(255,255,255,.035); }
        /* unified confirmation dialog */
        .cf-modal { position: fixed; inset: 0; z-index: 240; display: grid; place-items: center; padding: 18px; }
        .cf-modal[hidden] { display: none !important; }
        .cf-backdrop { position: absolute; inset: 0; background: rgba(3,5,9,.72); backdrop-filter: blur(6px); }
        .cf-panel {
          position: relative; width: min(420px,100%); padding: 22px; border-radius: 16px;
          border: 1px solid rgba(245,165,36,.3);
          background: linear-gradient(165deg, var(--panel3), var(--panel2) 45%, var(--panel));
          box-shadow: 0 30px 80px rgba(0,0,0,.6), inset 0 1px 0 rgba(255,255,255,.06);
          animation: cf-pop .18s ease;
        }
        @keyframes cf-pop { from { opacity: 0; transform: translateY(10px) scale(.98); } to { opacity: 1; transform: none; } }
        .cf-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
        .cf-head h2 { margin: 0; font-size: 1.05rem; }
        .cf-msg { color: var(--mut); margin: 0 0 20px; line-height: 1.55; }
        .cf-actions { display: flex; justify-content: flex-end; gap: 10px; }
        .file-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .file-chips:empty { display: none; }
        .file-chip {
          display: inline-flex; align-items: center; gap: 7px;
          padding: 6px 8px 6px 12px; border-radius: 999px;
          border: 1px solid var(--line2); background: rgba(255,255,255,.05);
          font-size: .82rem;
        }
        .file-chip-name { font-weight: 600; word-break: break-all; }
        .file-chip-size { color: var(--dim); font-size: .72rem; }
        .file-chip-x {
          width: 20px; height: 20px; border-radius: 50%; flex-shrink: 0;
          border: 1px solid var(--line2); background: rgba(255,255,255,.06);
          color: var(--txt); cursor: pointer; font-size: .8rem; line-height: 1;
          display: grid; place-items: center; padding: 0;
        }
        .file-chip-x:hover { background: rgba(240,86,98,.18); border-color: rgba(240,86,98,.5); color: #ff9aa2; }

        /* ===== redesign: ops console refresh ===== */
        :root {
          --bg0: #05070d; --bg1: #090d16;
          --panel: #0d1320; --panel2: #121a2a; --panel3: #182338;
          --line: rgba(148,163,184,.14); --line2: rgba(148,163,184,.28);
          --r: 16px; --r-sm: 11px;
          --sh: 0 18px 44px rgba(0,0,0,.5);
        }
        body {
          background:
            radial-gradient(1000px 480px at 92% -10%, rgba(245,165,36,.12), transparent 62%),
            radial-gradient(800px 480px at -6% 22%, rgba(74,168,255,.08), transparent 60%),
            radial-gradient(rgba(255,255,255,.05) 1px, transparent 1px),
            var(--bg0);
          background-size: auto, auto, 26px 26px, auto;
        }
        #sidebar {
          background: linear-gradient(180deg, #0c1220 0%, #070a12 70%);
          border-inline-end: 1px solid rgba(148,163,184,.16);
          box-shadow: 18px 0 44px rgba(0,0,0,.35);
          padding: 20px 14px 14px;
        }
        #sidebar .brand { padding: 4px 8px 20px; }
        #sidebar .brand .mark {
          width: 40px; height: 40px; border-radius: 12px;
          box-shadow: 0 8px 22px var(--amb-glow), inset 0 1px 0 rgba(255,255,255,.35);
        }
        #sidebar .sec { display: flex; align-items: center; gap: 9px; letter-spacing: .18em; padding: 18px 12px 8px; }
        #sidebar .sec::after { content: ""; flex: 1; height: 1px; background: linear-gradient(90deg, var(--line2), transparent); }
        [dir="rtl"] #sidebar .sec::after { background: linear-gradient(-90deg, var(--line2), transparent); }
        #sidebar a.lnk { padding: 9px 12px; border-radius: 12px; }
        #sidebar a.lnk .ic-tile {
          width: 32px; height: 32px; border-radius: 10px;
          background: linear-gradient(160deg, rgba(255,255,255,.07), rgba(255,255,255,.02));
          border: 1px solid var(--line);
        }
        #sidebar a.lnk.on {
          background: linear-gradient(90deg, rgba(245,165,36,.18), rgba(245,165,36,.05));
          border-color: rgba(245,165,36,.35);
          box-shadow: inset 3px 0 0 var(--amb), 0 8px 20px rgba(245,165,36,.12);
        }
        [dir="rtl"] #sidebar a.lnk.on { box-shadow: inset -3px 0 0 var(--amb), 0 8px 20px rgba(245,165,36,.12); }
        #sidebar a.lnk.on .ic-tile { box-shadow: 0 4px 14px var(--amb-glow); }
        #sidebar::-webkit-scrollbar { width: 6px; }
        .topbar {
          position: sticky; top: 14px;
          margin: 14px 22px 0; padding: 10px 16px;
          border: 1px solid rgba(255,255,255,.11); border-radius: 16px;
          background: rgba(11,15,24,.72);
          backdrop-filter: blur(16px) saturate(1.3);
          -webkit-backdrop-filter: blur(16px) saturate(1.3);
          box-shadow: 0 14px 36px rgba(0,0,0,.4), inset 0 1px 0 rgba(255,255,255,.06);
        }
        main { padding: 24px 26px 96px; }
        @media (max-width: 860px) { .topbar { margin: 10px 12px 0; } }
        .phead h1 { font-size: 1.7rem; font-weight: 800; letter-spacing: -.02em; }
        .phead .crumbs { font-size: .68rem; letter-spacing: .14em; text-transform: uppercase; color: var(--dim); }
        .kpi {
          border-radius: 18px; padding: 20px;
          background: linear-gradient(165deg, var(--panel3), var(--panel2) 45%, var(--panel));
          box-shadow: 0 14px 36px rgba(0,0,0,.38), inset 0 1px 0 rgba(255,255,255,.06);
        }
        .kpi .val { font-size: 1.9rem; font-weight: 700; letter-spacing: -.03em; }
        .kpi.brand::after { background: radial-gradient(circle, rgba(245,165,36,.16), transparent 70%); }
        .kpi.ok::after { background: radial-gradient(circle, rgba(61,220,132,.14), transparent 70%); }
        .kpi.bad::after { background: radial-gradient(circle, rgba(240,86,98,.14), transparent 70%); }
        .kpi.warn::after { background: radial-gradient(circle, rgba(245,165,36,.14), transparent 70%); }
        .card {
          border-radius: 18px;
          background: linear-gradient(165deg, var(--panel3), var(--panel2) 45%, var(--panel));
          border-color: rgba(255,255,255,.09);
          box-shadow: 0 16px 40px rgba(0,0,0,.42), inset 0 1px 0 rgba(255,255,255,.05);
        }
        th {
          background: linear-gradient(180deg, rgba(24,32,48,.92), rgba(16,22,36,.92));
          backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
          padding: 13px 18px;
        }
        td { padding: 13px 18px; }
        tbody tr:hover td { background: rgba(245,165,36,.05); }
        .badge { padding: 4px 12px; box-shadow: inset 0 1px 0 rgba(255,255,255,.06); }
        .btn { border-radius: 11px; padding: 10px 18px; letter-spacing: .01em; }
        .alert { border-radius: 14px; border-inline-start-width: 3px; box-shadow: 0 10px 28px rgba(0,0,0,.35); }
        .pg { border-radius: 11px; background: rgba(255,255,255,.03); }
        label { color: var(--txt); font-weight: 600; }
        input, select, textarea { border-radius: 11px; background: rgba(0,0,0,.38); }
        .def { border-radius: 16px; }
        .def > div { background: linear-gradient(160deg, var(--panel2), var(--panel)); }
        .stat { border-radius: 16px; background: linear-gradient(165deg, var(--panel2), var(--panel)); }
        .imgdrop { border-radius: 16px; }
        code { border-radius: 7px; }
        /* sidebar nav polish */
        #sidebar nav { gap: 3px; }
        #sidebar .sec { padding: 20px 12px 8px; }
        #sidebar nav .sec:first-child { padding-top: 4px; }
        #sidebar a.lnk { font-size: .9rem; font-weight: 550; letter-spacing: .005em; }
        #sidebar a.lnk .ic-tile { transition: all var(--tr); }
        #sidebar a.lnk:hover .ic-tile {
          color: var(--amb2); border-color: rgba(245,165,36,.35);
          transform: translateY(-1px);
        }
        #sidebar a.lnk.on { font-weight: 700; color: #ffe1a1; }
        #sidebar a.lnk.on .ic-tile { color: var(--amb-ink); }
        .side-foot { border-top: 1px solid var(--line); padding-top: 12px; margin-top: 18px; }
        #sidebar .ver { letter-spacing: .08em; }
        /* settings tabs + sticky save bar */
        .set-tabs {
          display: flex; gap: 8px; flex-wrap: wrap;
          margin: 0 0 20px; padding: 8px;
          position: sticky; top: 88px; z-index: 15;
          border-radius: 16px; border: 1px solid var(--line);
          background: rgba(11,15,24,.78);
          backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
          box-shadow: 0 12px 32px rgba(0,0,0,.35);
        }
        .set-tabs button {
          background: transparent; border: 1px solid transparent; color: var(--mut);
          padding: 8px 15px; border-radius: 11px; cursor: pointer;
          font-family: var(--sans); font-size: .85rem; font-weight: 600;
          transition: all var(--tr);
        }
        .set-tabs button:hover { color: #fff; background: rgba(255,255,255,.05); }
        .set-tabs button.on {
          background: linear-gradient(135deg, var(--amb2), var(--amb));
          color: var(--amb-ink); font-weight: 800;
          box-shadow: 0 6px 18px var(--amb-glow);
        }
        [data-tab-panel][hidden] { display: none !important; }
        .set-savebar {
          position: sticky; bottom: 14px; z-index: 15;
          display: flex; justify-content: flex-end;
          margin-top: 20px; padding: 12px;
          border-radius: 16px; border: 1px solid var(--line);
          background: rgba(11,15,24,.78);
          backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
          box-shadow: 0 14px 36px rgba(0,0,0,.4);
        }
        #settings-form { margin-bottom: 22px; }
        input:disabled, select:disabled, textarea:disabled { opacity: .45; cursor: not-allowed; }
        input:-webkit-autofill, textarea:-webkit-autofill, select:-webkit-autofill {
          -webkit-text-fill-color: var(--txt);
          -webkit-box-shadow: 0 0 0 60px #121826 inset;
          transition: background-color 9999s ease-out;
        }
    </style>
</head>
<body>
<a class="skip-link" href="#main">{{ __('Skip to content') }}</a>
<div class="scrim" id="scrim"></div>
<aside id="sidebar">
    <a class="brand" href="{{ route('admin.dashboard') }}">
        <span class="mark"><svg width="20" height="20" viewBox="0 0 32 32" aria-hidden="true"><rect x="4" y="4" width="24" height="24" rx="4" fill="#221303"/><rect x="9" y="9" width="14" height="4" fill="#f5a524"/><rect x="9" y="15" width="14" height="4" fill="#f5a524"/><circle cx="23" cy="23" r="2.4" fill="#f5a524"/></svg></span>
        <span>Devliopay Ops<small>control center</small></span>
    </a>
    @php($r = request()->route()->getName())
    @php($ic = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"')
    <nav>
        <div class="sec">{{ __('Overview') }}</div>
    <a class="lnk {{ str_starts_with($r, 'admin.dashboard') ? 'on' : '' }}" href="{{ route('admin.dashboard') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg></span>{{ __('Dashboard') }}</a>
    <div class="sec">{{ __('Catalog') }}</div>
    <a class="lnk {{ str_starts_with($r, 'admin.products') ? 'on' : '' }}" href="{{ route('admin.products.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg></span>{{ __('Products') }}@if(($adminBadges['products'] ?? 0) > 0)<span class="nav-badge">{{ $adminBadges['products'] }}</span>@endif</a>
    <a class="lnk {{ str_starts_with($r, 'admin.categories') ? 'on' : '' }}" href="{{ route('admin.categories.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M20.59 13.41 11 3.83A2 2 0 0 0 9.59 3.24H4a1 1 0 0 0-1 1v5.59a2 2 0 0 0 .59 1.41l9.58 9.59a2 2 0 0 0 2.83 0l4.59-4.59a2 2 0 0 0 0-2.83z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg></span>{{ __('Categories') }}</a>
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.config-options') ? 'on' : '' }}" href="{{ route('admin.config-options.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/></svg></span>{{ __('Config options') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.custom-fields') ? 'on' : '' }}" href="{{ route('admin.custom-fields.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></span>{{ __('Custom fields') }}</a>@endrole
    <div class="sec">{{ __('Sales') }}</div>
    <a class="lnk {{ str_starts_with($r, 'admin.orders') ? 'on' : '' }}" href="{{ route('admin.orders.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg></span>{{ __('Orders') }}</a>
    <a class="lnk {{ str_starts_with($r, 'admin.invoices') ? 'on' : '' }}" href="{{ route('admin.invoices.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1z"/><path d="M8 7h8M8 11h8M8 15h5"/></svg></span>{{ __('Invoices') }}@if(($adminBadges['invoices'] ?? 0) > 0)<span class="nav-badge">{{ $adminBadges['invoices'] }}</span>@endif</a>
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.coupons') ? 'on' : '' }}" href="{{ route('admin.coupons.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/><path d="M13 5v2M13 11v2M13 17v2"/></svg></span>{{ __('Coupons') }}</a>@endrole
    <a class="lnk {{ str_starts_with($r, 'admin.users') ? 'on' : '' }}" href="{{ route('admin.users.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>{{ __('Clients') }}</a>
    <div class="sec">{{ __('Services') }}</div>
    <a class="lnk {{ str_starts_with($r, 'admin.services') ? 'on' : '' }}" href="{{ route('admin.services.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><rect x="2" y="3" width="20" height="7" rx="2"/><rect x="2" y="14" width="20" height="7" rx="2"/><path d="M6 6.5h.01M6 17.5h.01"/></svg></span>{{ __('Services') }}@if(($adminBadges['services'] ?? 0) > 0)<span class="nav-badge">{{ $adminBadges['services'] }}</span>@endif</a>
    <a class="lnk {{ str_starts_with($r, 'admin.cancellations') ? 'on' : '' }}" href="{{ route('admin.cancellations.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/></svg></span>{{ __('Cancellations') }}@if(($adminBadges['cancellations'] ?? 0) > 0)<span class="nav-badge">{{ $adminBadges['cancellations'] }}</span>@endif</a>
    <div class="sec">{{ __('Support') }}</div>
    <a class="lnk {{ str_starts_with($r, 'admin.tickets') ? 'on' : '' }}" href="{{ route('admin.tickets.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></span>{{ __('Tickets') }}@if(($adminBadges['tickets'] ?? 0) > 0)<span class="nav-badge">{{ $adminBadges['tickets'] }}</span>@endif</a>
    <a class="lnk {{ str_starts_with($r, 'admin.canned') ? 'on' : '' }}" href="{{ route('admin.canned.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22z"/></svg></span>{{ __('Canned replies') }}</a>
    <a class="lnk {{ str_starts_with($r, 'admin.announcements') ? 'on' : '' }}" href="{{ route('admin.announcements.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg></span>{{ __('Announcements') }}</a>
    <a class="lnk {{ str_starts_with($r, 'admin.faqs') ? 'on' : '' }}" href="{{ route('admin.faqs.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3M12 17h.01"/></svg></span>{{ __('FAQs') }}</a>
    <a class="lnk {{ str_starts_with($r, 'admin.testimonials') ? 'on' : '' }}" href="{{ route('admin.testimonials.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="m12 2 3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/></svg></span>{{ __('Testimonials') }}</a>
    <div class="sec">{{ __('System') }}</div>
    <a class="lnk {{ str_starts_with($r, 'admin.notifications') ? 'on' : '' }}" href="{{ route('admin.notifications.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg></span>{{ __('Notifications') }}</a>
    @role('admin|accountant')<a class="lnk {{ str_starts_with($r, 'admin.reports') ? 'on' : '' }}" href="{{ route('admin.reports.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M7 13v4M12 9v8M17 5v12"/></svg></span>{{ __('Reports') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.gateways') ? 'on' : '' }}" href="{{ route('admin.gateways.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg></span>{{ __('Gateways') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.servers') ? 'on' : '' }}" href="{{ route('admin.servers.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3M15 1v3M9 20v3M15 20v3M1 9h3M1 15h3M20 9h3M20 15h3"/></svg></span>{{ __('Servers') }}</a>@endrole
    <a class="lnk {{ str_starts_with($r, 'admin.themes') ? 'on' : '' }}" href="{{ route('admin.themes.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg></span>{{ __('Themes') }}</a>
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.extensions') ? 'on' : '' }}" href="{{ route('admin.extensions.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M14 3v4a2 2 0 0 0 2 2h4"/><path d="M18 21H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h6l6 6v4"/><path d="M14 3v4h4"/></svg></span>{{ __('Extensions') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.settings') ? 'on' : '' }}" href="{{ route('admin.settings.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></span>{{ __('Settings') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.logs') ? 'on' : '' }}" href="{{ route('admin.logs.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg></span>{{ __('Activity Log') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.email-logs') ? 'on' : '' }}" href="{{ route('admin.email-logs.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg></span>{{ __('Email logs') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.cron') ? 'on' : '' }}" href="{{ route('admin.cron.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg></span>{{ __('Cron statistics') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.api-keys') ? 'on' : '' }}" href="{{ route('admin.api-keys.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><circle cx="7.5" cy="15.5" r="4.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3"/></svg></span>{{ __('API keys') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.oauth-clients') ? 'on' : '' }}" href="{{ route('admin.oauth-clients.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>{{ __('OAuth clients') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.updates') ? 'on' : '' }}" href="{{ route('admin.updates.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></svg></span>{{ __('Updates') }}@if((cache('devliopay:latest_release')['update_available'] ?? false))<span class="nav-badge">!</span>@endif</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.backups') ? 'on' : '' }}" href="{{ route('admin.backups.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/></svg></span>{{ __('Backups') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.sessions') ? 'on' : '' }}" href="{{ route('admin.sessions.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg></span>{{ __('Active sessions') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.mass-mail') ? 'on' : '' }}" href="{{ route('admin.mass-mail.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M4 4h16v12H4z"/><path d="m4 4 8 7 8-7M19 20l3-3m-3 3-3-3m3 3v-4"/></svg></span>{{ __('Mass mail') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.importer') ? 'on' : '' }}" href="{{ route('admin.importer.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M12 3v12m0 0-4-4m4 4 4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg></span>{{ __('Importer') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.developer-docs') ? 'on' : '' }}" href="{{ route('admin.developer-docs.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/></svg></span>{{ __('Developer docs') }}</a>@endrole
    <a class="lnk {{ str_starts_with($r, 'admin.health') ? 'on' : '' }}" href="{{ route('admin.health.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg></span>{{ __('Health') }}</a>
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.failed-jobs') ? 'on' : '' }}" href="{{ route('admin.failed-jobs.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4M12 17h.01"/></svg></span>{{ __('Failed jobs') }}@if(($adminBadges['failed_jobs'] ?? 0) > 0)<span class="nav-badge">{{ $adminBadges['failed_jobs'] }}</span>@endif</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.webhook-deliveries') ? 'on' : '' }}" href="{{ route('admin.webhook-deliveries.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg></span>{{ __('Webhook deliveries') }}</a>@endrole
    @role('admin')<a class="lnk {{ str_starts_with($r, 'admin.webhooks') ? 'on' : '' }}" href="{{ route('admin.webhooks.index') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg></span>{{ __('Webhook endpoints') }}</a>@endrole
    <div class="sec">{{ __('Store') }}</div>
    <a class="lnk" href="{{ route('home') }}"><span class="ic-tile"><svg class="ic" viewBox="0 0 24 24" {!! $ic !!}><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14 21 3"/></svg></span>{{ __('Storefront') }}</a>
    </nav>
    <div class="side-foot">
        <div class="ver">Devliopay Ops · v2</div>
    </div>
</aside>
<div class="maincol">
<header class="topbar">
    <button class="iconbtn navtoggle" id="navtoggle" aria-label="Menu" type="button"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    <span class="envpill"><span class="dot"></span>{{ config('app.env') }}</span>
    <span class="sp"></span>
    <a class="topbtn" href="{{ route('home') }}"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14 21 3"/></svg>{{ __('Storefront') }}</a>
    <span class="userchip"><span class="avatar">{{ mb_substr(auth()->user()->name ?? 'A', 0, 1) }}</span><span class="uname">{{ auth()->user()->name ?? '' }}</span></span>
    <form class="inline" method="POST" action="{{ route('logout') }}">@csrf<button class="iconbtn" aria-label="Logout" title="Logout" type="submit"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><path d="M12 2v10"/></svg></button></form>
</header>
<main id="main" tabindex="-1">
    @if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
    @if(session('gateway_error'))<div class="alert" style="background:rgba(240,86,98,.09);border:1px solid rgba(240,86,98,.45);color:#ff9aa2">{{ session('gateway_error') }}</div>@endif
    @if($errors->any())<div class="alert" style="background:rgba(240,86,98,.09);border:1px solid rgba(240,86,98,.45);color:#ff9aa2">{{ $errors->first() }}</div>@endif
    @yield('content')
</main>
</div>
<script>
(function () {
    var btn = document.getElementById('navtoggle');
    var scrim = document.getElementById('scrim');
    if (btn) btn.addEventListener('click', function () { document.body.classList.toggle('nav-open'); });
    if (scrim) scrim.addEventListener('click', function () { document.body.classList.remove('nav-open'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') document.body.classList.remove('nav-open'); });

    // Keep the sidebar scroll position across page loads.
    var side = document.getElementById('sidebar');
    if (side) {
        var KEY = 'devliopay-admin-nav-scroll';
        var saved = null;
        try { saved = sessionStorage.getItem(KEY); } catch (e) {}
        if (saved !== null && saved !== '') {
            side.scrollTop = parseInt(saved, 10) || 0;
        } else {
            var on = side.querySelector('a.lnk.on');
            if (on && on.scrollIntoView) on.scrollIntoView({ block: 'nearest' });
        }
        var timer = null;
        side.addEventListener('scroll', function () {
            if (timer) clearTimeout(timer);
            timer = setTimeout(function () {
                try { sessionStorage.setItem(KEY, String(side.scrollTop)); } catch (e) {}
            }, 150);
        }, { passive: true });
        side.addEventListener('click', function () {
            try { sessionStorage.setItem(KEY, String(side.scrollTop)); } catch (e) {}
        });
    }
})();
</script>
<script>
(function () {
    document.querySelectorAll('input.multi-file[type="file"]').forEach(function (input) {
        var wrap = input.closest('div') || input.parentElement;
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
@include('admin.partials.confirm-dialog')
</body>
</html>
