/* PRIME DIPLOMATS admin: sidebar, tooltips, menus, notifications, dashboard chart and clock. */
(function () {
    'use strict';

    var STORE_KEY = 'pd.sidebar';
    var shell = document.querySelector('.admin-shell');
    var sidebar = document.getElementById('admin-sidebar');
    var toggle = document.getElementById('sidebar-toggle');
    var mobile = window.matchMedia('(max-width: 900px)');
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function store(op, value) {
        try {
            if (op === 'get') return window.localStorage.getItem(STORE_KEY);
            window.localStorage.setItem(STORE_KEY, value);
        } catch (e) { /* storage unavailable */ }
        return null;
    }

    /* ---------- Sidebar ---------- */
    var tip = null;
    function hideTip() { if (tip) tip.classList.remove('is-visible'); }

    function isOpen() {
        return mobile.matches ? shell.classList.contains('sidebar-open') : !shell.classList.contains('sidebar-collapsed');
    }
    function sync() { if (toggle) toggle.setAttribute('aria-expanded', String(isOpen())); }

    if (shell && sidebar && toggle) {
        toggle.addEventListener('click', function () {
            if (mobile.matches) {
                shell.classList.toggle('sidebar-open');
            } else {
                shell.classList.toggle('sidebar-collapsed');
                store('set', shell.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
                hideTip();
            }
            sync();
        });
        shell.addEventListener('click', function (e) {
            if (e.target.closest('[data-sidebar-close], .admin-sidebar a')) {
                shell.classList.remove('sidebar-open');
                sync();
            }
        });
        mobile.addEventListener('change', function () {
            shell.classList.remove('sidebar-open');
            shell.classList.toggle('sidebar-collapsed', !mobile.matches && store('get') === 'collapsed');
            hideTip();
            sync();
        });
        sync();

        /* Tooltips: only while the rail is collapsed on desktop. */
        tip = document.createElement('div');
        tip.className = 'pd-tooltip';
        tip.setAttribute('role', 'tooltip');
        document.body.appendChild(tip);

        var showTip = function (e) {
            var el = e.target.closest ? e.target.closest('[data-tooltip]') : null;
            if (!el || mobile.matches || !shell.classList.contains('sidebar-collapsed')) return;
            var r = el.getBoundingClientRect();
            tip.textContent = el.getAttribute('data-tooltip');
            tip.style.top = (r.top + r.height / 2) + 'px';
            tip.style.left = (r.right + 12) + 'px';
            tip.classList.add('is-visible');
        };
        sidebar.addEventListener('mouseover', showTip);
        sidebar.addEventListener('focusin', showTip);
        sidebar.addEventListener('mouseout', hideTip);
        sidebar.addEventListener('focusout', hideTip);
        sidebar.addEventListener('scroll', hideTip);
    }

    /* ---------- Dropdown menus (notifications + profile) ---------- */
    var menus = [];
    function setMenu(m, open) {
        m.panel.classList.toggle('is-open', open);
        m.btn.setAttribute('aria-expanded', String(open));
    }
    function closeMenus() { menus.forEach(function (m) { setMenu(m, false); }); }
    function addMenu(btnId, panelId) {
        var btn = document.getElementById(btnId), panel = document.getElementById(panelId);
        if (!btn || !panel) return;
        var m = { btn: btn, panel: panel };
        menus.push(m);
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var willOpen = !panel.classList.contains('is-open');
            closeMenus();
            if (willOpen) setMenu(m, true);
        });
    }
    addMenu('nf-toggle', 'nf-panel');
    addMenu('pf-toggle', 'pf-panel');
    document.addEventListener('click', function (e) {
        menus.forEach(function (m) {
            if (!m.panel.contains(e.target) && !m.btn.contains(e.target)) setMenu(m, false);
        });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        menus.forEach(function (m) {
            if (m.panel.classList.contains('is-open')) { setMenu(m, false); m.btn.focus(); }
        });
        if (shell && shell.classList.contains('sidebar-open')) {
            shell.classList.remove('sidebar-open');
            sync();
            if (toggle) toggle.focus();
        }
    });

    /* ---------- Notifications ---------- */
var nf = document.getElementById('nf');

if (nf) {
    var nfPanel = document.getElementById('nf-panel');
    var nfClose = document.getElementById('nf-close');

    // Close notifications using the close button.
    if (nfClose && nfPanel) {
        nfClose.addEventListener('click', function () {
            nfPanel.classList.remove('is-open');

            var nfToggle = document.getElementById('nf-toggle');
            if (nfToggle) {
                nfToggle.setAttribute('aria-expanded', 'false');
                nfToggle.focus();
            }
        });
    }

    if (nf.getAttribute('data-tracked') === '1') {
        var badge = document.getElementById('nf-badge');
        var readAll = document.getElementById('nf-read-all');
        var line = document.getElementById('nf-status');
        var list = document.getElementById('nf-list');
        var busy = false;

        function showEmptyMessage() {
            if (list && list.children.length === 0) {
                list.remove();

                var empty = document.createElement('p');
                empty.className = 'nf-empty';
                empty.textContent = 'You are all caught up. No unread notifications.';
                nfPanel.insertBefore(empty, line);
            }
        }

        function render(unread) {
            if (badge) {
                badge.textContent = unread > 99 ? '99+' : String(unread);
                badge.hidden = unread < 1;
                badge.classList.toggle('is-pulsing', unread > 0);
            }

            if (readAll) {
                readAll.hidden = unread < 1;
            }
        }

        function send(action, id, controls) {
            if (busy) return;

            busy = true;
            controls.forEach(function (control) {
                control.disabled = true;
            });

            if (line) line.textContent = '';

            var body = new URLSearchParams();
            body.set('action', action);
            body.set('csrf_token', nf.getAttribute('data-csrf') || '');

            if (id) body.set('id', id);

            fetch(nf.getAttribute('data-endpoint'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'fetch'
                },
                body: body
            })
            .then(function (response) {
                return response.json().catch(function () {
                    return {};
                }).then(function (data) {
                    if (!response.ok || !data.ok) {
                        throw new Error(
                            data.message || 'Something went wrong. Please try again.'
                        );
                    }

                    return data;
                });
            })
            .then(function (data) {
                if (action === 'mark_all') {
                    if (list) {
                        list.innerHTML = '';
                    }

                    showEmptyMessage();
                } else {
                    var item = nf.querySelector(
                        '.nf-item[data-id="' + id + '"]'
                    );

                    if (item) {
                        item.remove();
                    }

                    showEmptyMessage();
                }

                render(data.unread);
            })
            .catch(function (error) {
                if (line) line.textContent = error.message;

                controls.forEach(function (control) {
                    control.disabled = false;
                });
            })
            .then(function () {
                busy = false;

                if (readAll) {
                    readAll.disabled = false;
                }
            });
        }

        nf.addEventListener('click', function (event) {
            var one = event.target.closest('[data-nf-read]');

            if (one) {
                send(
                    'mark_read',
                    one.getAttribute('data-nf-read'),
                    [one]
                );
            } else if (readAll && event.target === readAll) {
                send('mark_all', null, [readAll]);
            }
        });
    }
}

    /* ---------- Dashboard clock (Africa/Dar_es_Salaam) ---------- */
    var dEl = document.getElementById('dash-date'), tEl = document.getElementById('dash-time');
    if (dEl && tEl && window.Intl && Intl.DateTimeFormat) {
        var fmt = new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Africa/Dar_es_Salaam', weekday: 'long', day: 'numeric', month: 'long',
            year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false
        });
        var tick = function () {
            var p = {};
            fmt.formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; });
            dEl.textContent = p.weekday + ', ' + parseInt(p.day, 10) + ' ' + p.month + ' ' + p.year;
            tEl.textContent = p.hour + ':' + p.minute;
        };
        tick();
        setInterval(tick, 20000);
    }

    /* ---------- Registration trend chart ---------- */
    var host = document.getElementById('dash-chart');
    if (host) {
        var pts = [];
        try { pts = JSON.parse(host.getAttribute('data-points') || '[]'); } catch (e) { pts = []; }
        if (pts.length) drawChart(host, pts);
    }

    function drawChart(host, pts) {
        var NS = 'http://www.w3.org/2000/svg';
        var W = 640, H = 270, padL = 30, padR = 30, padT = 36, padB = 58;
        var iw = W - padL - padR, ih = H - padT - padB;
        var max = Math.max(4, Math.ceil(Math.max.apply(null, pts.map(function (p) { return p.count; })) * 1.15));
        var step = pts.length > 1 ? iw / (pts.length - 1) : 0;
        var base = padT + ih;
        var xy = pts.map(function (p, i) { return { x: padL + i * step, y: base - 12 - (p.count / max) * (ih - 12), p: p }; });

        function el(name, attrs, parent) {
            var n = document.createElementNS(NS, name);
            Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
            if (parent) parent.appendChild(n);
            return n;
        }
        function clamp(v) { return Math.min(base, Math.max(padT, v)); }

        // Smooth line: Catmull-Rom converted to cubic Bezier, clamped so it never leaves the plot.
        var d = 'M' + xy[0].x + ',' + xy[0].y;
        for (var i = 0; i < xy.length - 1; i++) {
            var p0 = xy[i - 1] || xy[i], p1 = xy[i], p2 = xy[i + 1], p3 = xy[i + 2] || p2;
            d += ' C' + (p1.x + (p2.x - p0.x) / 6) + ',' + clamp(p1.y + (p2.y - p0.y) / 6) +
                 ' ' + (p2.x - (p3.x - p1.x) / 6) + ',' + clamp(p2.y - (p3.y - p1.y) / 6) +
                 ' ' + p2.x + ',' + p2.y;
        }
        var last = xy[xy.length - 1];

        var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': 'Registrations per day for the last 7 days' });
        var gid = 'dash-grad';
        var defs = el('defs', {}, svg);
        var grad = el('linearGradient', { id: gid, x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
        el('stop', { offset: '0%', 'stop-color': '#1769C2', 'stop-opacity': '.28' }, grad);
        el('stop', { offset: '100%', 'stop-color': '#1769C2', 'stop-opacity': '0' }, grad);

        xy.forEach(function (o) { el('line', { x1: o.x, x2: o.x, y1: padT - 8, y2: base, stroke: '#E3EAF4', 'stroke-width': 1 }, svg); });
        el('line', { x1: padL, x2: W - padR, y1: base, y2: base, stroke: '#E3EAF4', 'stroke-width': 1 }, svg);

        var area = el('path', { d: d + ' L' + last.x + ',' + base + ' L' + xy[0].x + ',' + base + ' Z', fill: 'url(#' + gid + ')' }, svg);
        var line = el('path', { d: d, fill: 'none', stroke: '#1769C2', 'stroke-width': 3, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }, svg);

        var tipEl = document.createElement('div');
        tipEl.className = 'dash-tip';

        var dots = [];
        xy.forEach(function (o) {
            var g = el('g', {}, svg);
            var hit = el('circle', { cx: o.x, cy: o.y, r: 18, fill: 'transparent', tabindex: 0, class: 'dash-hit', role: 'img',
                'aria-label': o.p.date + ': ' + o.p.count + (o.p.count === 1 ? ' registration' : ' registrations') }, g);
            var dot = el('circle', { cx: o.x, cy: o.y, r: 5, fill: '#1769C2', stroke: '#fff', 'stroke-width': 2, 'pointer-events': 'none' }, g);
            dots.push(dot);
            var t = el('text', { x: o.x, y: o.y - 13, 'text-anchor': 'middle', 'font-size': 13, 'font-weight': 600, fill: o.p.count ? '#142B52' : '#9AA7BA', 'pointer-events': 'none' }, g);
            t.textContent = o.p.count;
            var l1 = el('text', { x: o.x, y: base + 24, 'text-anchor': 'middle', 'font-size': 12, 'font-weight': 500, fill: '#52627A' }, svg);
            l1.textContent = o.p.label;
            var l2 = el('text', { x: o.x, y: base + 41, 'text-anchor': 'middle', 'font-size': 11.5, fill: '#8491A5' }, svg);
            l2.textContent = o.p.date;

            function show() {
                var scale = svg.getBoundingClientRect().width / W;
                tipEl.textContent = o.p.date + ': ' + o.p.count + (o.p.count === 1 ? ' registration' : ' registrations');
                tipEl.style.left = (o.x * scale) + 'px';
                tipEl.style.top = (o.y * scale - 12) + 'px';
                tipEl.classList.add('is-visible');
            }
            function hide() { tipEl.classList.remove('is-visible'); }
            hit.addEventListener('mouseenter', show);
            hit.addEventListener('mouseleave', hide);
            hit.addEventListener('focus', show);
            hit.addEventListener('blur', hide);
        });

        host.appendChild(svg);
        host.appendChild(tipEl);

        if (!reduceMotion && line.getTotalLength) {
            var len = line.getTotalLength();
            line.style.strokeDasharray = len;
            line.style.strokeDashoffset = len;
            area.style.opacity = 0;
            dots.forEach(function (c) { c.style.opacity = 0; });
            requestAnimationFrame(function () {
                line.style.transition = 'stroke-dashoffset 1s ease';
                area.style.transition = 'opacity .8s ease .4s';
                line.style.strokeDashoffset = 0;
                area.style.opacity = 1;
                dots.forEach(function (c, k) { c.style.transition = 'opacity .3s ease ' + (0.15 * k) + 's'; c.style.opacity = 1; });
            });
        }
    }
})();
