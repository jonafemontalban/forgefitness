document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var cfg = document.getElementById('dash-config');
    if (!cfg) { return; }
    var url = cfg.getAttribute('data-url');
    var loginUrl = cfg.getAttribute('data-login-url');
    var filters = {};

    // SAFETY: every value from the log is put on the page with textContent.
    // textContent never runs HTML, so a username like <script>alert(1)</script>
    // is shown as plain text instead of running in the admin's browser.
    function make(tag, text, cls) {
        var e = document.createElement(tag);
        if (text !== undefined && text !== null) { e.textContent = String(text); }
        if (cls) { e.className = cls; }
        return e;
    }

    function clear(node) {
        while (node.firstChild) { node.removeChild(node.firstChild); }
    }

    function fillRows(tbodyId, rows, columns, emptyText, build) {
        var body = document.getElementById(tbodyId);
        clear(body);
        if (!rows.length) {
            var tr = document.createElement('tr');
            var td = make('td', emptyText, 'none');
            td.colSpan = columns;
            tr.appendChild(td);
            body.appendChild(tr);
            return;
        }
        rows.forEach(function (r) {
            var tr = document.createElement('tr');
            build(r).forEach(function (cell) { tr.appendChild(cell); });
            body.appendChild(tr);
        });
    }

    var CARD_LABELS = [
        ['logins_ok', 'Successful log-ins'],
        ['logins_failed', 'Failed log-ins'],
        ['locked_now', 'Accounts locked now'],
        ['ips_blocked', 'IPs blocked now'],
        ['otp_sent', 'OTPs sent'],
        ['otp_failed', 'OTPs failed'],
        ['alerts_sent', 'Alert emails sent']
    ];

    function renderCards(summary) {
        var box = document.getElementById('dash-cards');
        clear(box);
        CARD_LABELS.forEach(function (c) {
            var card = make('div', null, 'stat');
            card.appendChild(make('div', summary[c[0]], 'num'));
            card.appendChild(make('div', c[1], 'lbl'));
            box.appendChild(card);
        });
    }

    function renderBars(hours) {
        var box = document.getElementById('dash-bars');
        clear(box);
        var max = 1;
        hours.forEach(function (h) { if (h.count > max) { max = h.count; } });

        hours.forEach(function (h, i) {
            var col = make('div', null, 'bar-col');
            col.title = h.label + ': ' + h.count + ' failed log-in(s)';
            col.appendChild(make('div', h.count > 0 ? h.count : '', 'bar-count'));
            var track = make('div', null, 'bar-track');
            var bar = make('div', null, 'bar');
            bar.style.height = Math.round((h.count / max) * 100) + '%';
            track.appendChild(bar);
            col.appendChild(track);
            col.appendChild(make('div', i % 3 === 0 ? h.label : '', 'bar-label'));
            box.appendChild(col);
        });
    }

    function render(d) {
        document.getElementById('dash-updated').textContent = 'Last updated: ' + d.generated_at;
        renderCards(d.summary);
        renderBars(d.hourly);

        fillRows('dash-ips', d.top_ips, 3, 'No failed log-ins in the last 24 hours.', function (r) {
            return [make('td', r.ip), make('td', r.failures), make('td', r.blocked ? 'Yes' : 'No')];
        });

        fillRows('dash-flags', d.flags, 5, 'No flags yet. Run the monitoring script.', function (r) {
            var sev = make('td', r.severity, r.severity === 'HIGH' ? 'sev-high' : (r.severity === 'MED' ? 'sev-med' : 'sev-low'));
            return [sev, make('td', r.pattern), make('td', r.target, 'cell-wrap'), make('td', r.details, 'cell-wrap'), make('td', r.flag_date)];
        });

        fillRows('dash-events', d.events, 6, 'No events match.', function (r) {
            return [
                make('td', r.created_at),
                make('td', r.event_type),
                make('td', r.username_typed, 'cell-wrap'),
                make('td', r.user_id),
                make('td', r.ip_address),
                make('td', r.details, 'cell-wrap')
            ];
        });
    }

    function refresh() {
        var query = new URLSearchParams(filters).toString();
        fetch(url + (query ? '?' + query : ''), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (r) {
            var type = r.headers.get('content-type') || '';
            if (!r.ok || r.redirected || type.indexOf('json') === -1) {
                window.location.href = loginUrl;   // session ended, or not an admin
                throw new Error('stop');
            }
            return r.json();
        }).then(render).catch(function () { /* keep what is on screen */ });
    }

    var form = document.getElementById('dash-filter');
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        filters = {};
        ['from', 'to', 'type', 'user', 'ip'].forEach(function (name) {
            var v = form.elements[name].value.trim();
            if (v !== '') { filters[name] = v; }
        });
        refresh();
    });
    document.getElementById('f-reset').addEventListener('click', function () {
        form.reset();
        filters = {};
        refresh();
    });

    refresh();
    setInterval(refresh, 60000);   // auto-refresh every 60 seconds
});