/* Echelon 3 - Appearance page: custom theme editor.
   The colour arithmetic below mirrors inc/themes.php (echThemePalette) so the preview shows what
   the server will produce. Nothing here is sent anywhere until "Save custom theme" is pressed. */
(function () {
    'use strict';
    var DATA = window.APPEARANCE;
    var form = document.getElementById('ap-form');
    if (!DATA || !form) { return; }

    var KEYS = Object.keys(DATA.keys);
    var MODES = ['light', 'dark'];
    var msg = document.getElementById('ap-msg');

    /* ---------- colour helpers (same maths as PHP) ---------- */
    function hex(v) {
        v = String(v || '').trim().toLowerCase();
        var m = /^#?([0-9a-f]{3})$/.exec(v);
        if (m) { return '#' + m[1].split('').map(function (c) { return c + c; }).join(''); }
        m = /^#?([0-9a-f]{6})$/.exec(v);
        return m ? '#' + m[1] : null;
    }
    function rgb(h) { h = h.slice(1); return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)]; }
    function fromRgb(r, g, b) {
        function f(n) { n = Math.max(0, Math.min(255, Math.round(n))); return (n < 16 ? '0' : '') + n.toString(16); }
        return '#' + f(r) + f(g) + f(b);
    }
    function mix(a, b, t) {
        var x = rgb(a), y = rgb(b);
        return fromRgb(x[0] + (y[0] - x[0]) * t, x[1] + (y[1] - x[1]) * t, x[2] + (y[2] - x[2]) * t);
    }
    function lum(h) {
        var c = rgb(h).map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
        return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
    }
    function contrast(a, b) { var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
    function readable(fg, bg, toward) {
        for (var i = 0; i <= 20; i++) { var c = mix(fg, toward, i / 20); if (contrast(c, bg) >= 4.5) { return c; } }
        return toward;
    }
    function on(bg) { var d = '#14100c'; return contrast(bg, '#ffffff') >= contrast(bg, d) ? '#ffffff' : d; }

    function palette(c, mode) {
        var dark = mode === 'dark', A = c.accent, bg = c.bg, card = c.card, tx = c.text, sb = c.sidebar, p = {};
        p['accent'] = A;
        p['accent-hover'] = dark ? mix(A, '#ffffff', 0.18) : mix(A, '#000000', 0.14);
        p['accent-soft'] = mix(card, A, dark ? 0.16 : 0.10);
        p['accent-line'] = mix(card, A, dark ? 0.38 : 0.32);
        p['accent-rgb'] = rgb(A).join(',');
        p['on-accent'] = on(A);
        p['accent-text'] = readable(A, card, tx);
        p['accent-text-hover'] = mix(p['accent-text'], tx, 0.30);
        p['bg'] = bg; p['card'] = card; p['text'] = tx;
        p['muted'] = mix(tx, card, dark ? 0.38 : 0.42);
        p['line'] = mix(card, tx, dark ? 0.14 : 0.11);
        p['line-soft'] = mix(card, tx, dark ? 0.09 : 0.06);
        p['surface-2'] = mix(card, tx, dark ? 0.04 : 0.03);
        p['row-alt'] = mix(card, tx, dark ? 0.025 : 0.015);
        p['row-hover'] = mix(card, A, dark ? 0.07 : 0.05);
        p['line-input'] = mix(card, tx, dark ? 0.24 : 0.20);
        p['line-hover'] = mix(card, tx, dark ? 0.32 : 0.27);
        p['dash'] = p['line-input'];
        p['slider-off'] = mix(card, tx, dark ? 0.26 : 0.22);
        p['sort-link'] = mix(card, tx, 0.32);
        p['disabled-text'] = mix(card, tx, 0.40);
        p['thumb-bg'] = p['surface-2'];
        var b = rgb(card), g = rgb(bg);
        p['topbar-bg'] = 'rgba(' + b.join(',') + ',.92)';
        p['sticky-bg'] = 'rgba(' + g.join(',') + ',.94)';
        p['ink'] = sb;
        if (lum(sb) < 0.40) {
            p['ink-2'] = mix(sb, '#ffffff', 0.06); p['ink-3'] = mix(sb, '#ffffff', 0.14);
            p['ink-text'] = mix(sb, '#ffffff', 0.66); p['ink-bright'] = mix(sb, '#ffffff', 0.95); p['ink-mute'] = mix(sb, '#ffffff', 0.42);
            p['accent-bright'] = contrast(A, sb) >= 3.5 ? A : mix(A, '#ffffff', 0.38);
        } else {
            p['ink-2'] = mix(sb, '#000000', 0.06); p['ink-3'] = mix(sb, '#000000', 0.13);
            p['ink-text'] = mix(sb, '#000000', 0.62); p['ink-bright'] = mix(sb, '#000000', 0.92); p['ink-mute'] = mix(sb, '#000000', 0.45);
            p['accent-bright'] = contrast(A, sb) >= 3.5 ? A : mix(A, '#000000', 0.25);
        }
        return p;
    }

    /* ---------- reading / writing the form ---------- */
    function inputs(mode, key) {
        return form.querySelectorAll('[data-mode="' + mode + '"][data-key="' + key + '"]');
    }
    function readMode(mode) {
        var c = {};
        KEYS.forEach(function (k) { c[k] = hex(inputs(mode, k)[1].value) || hex(inputs(mode, k)[0].value); });
        return c;
    }
    function setMode(mode, set) {
        KEYS.forEach(function (k) {
            var h = hex(set[k]);
            if (!h) { return; }
            var pair = inputs(mode, k);
            pair[0].value = h; pair[1].value = h;
            pair[1].classList.remove('is-invalid');
        });
    }
    var radius = document.getElementById('ap-radius'), radiusOut = document.getElementById('ap-radius-out');
    var font = document.getElementById('ap-font'), sample = document.getElementById('ap-sample');

    function say(text, bad) {
        msg.textContent = text || '';
        msg.className = 'ap-msg' + (bad ? ' bad' : text ? ' good' : '');
    }

    /* ---------- preview ---------- */
    function render() {
        MODES.forEach(function (mode) {
            var col = form.querySelector('.ap-col[data-mode="' + mode + '"]');
            var prev = col.querySelector('.ap-prev');
            var c = readMode(mode);
            var ok = KEYS.every(function (k) { return !!c[k]; });
            if (!ok) { return; }
            var p = palette(c, mode);
            Object.keys(p).forEach(function (k) { prev.style.setProperty('--' + k, p[k]); });
            prev.style.setProperty('--r', radius.value + 'px');

            var list = col.querySelector('.ap-checks');
            var rows = [['Text on panels', contrast(c.text, c.card), 4.5], ['Accent on panels (buttons)', contrast(c.accent, c.card), 3], ['Text on the page', contrast(c.text, c.bg), 4.5]];
            list.innerHTML = '';
            rows.forEach(function (r) {
                var li = document.createElement('li');
                var good = r[1] >= r[2];
                li.className = good ? 'ok' : 'low';
                li.textContent = r[0] + ': ' + r[1].toFixed(1) + ':1' + (good ? '' : ' – hard to read');
                list.appendChild(li);
            });
        });
        radiusOut.textContent = radius.value;
        sample.style.fontFamily = DATA.fonts[font.value] || '';
    }

    form.addEventListener('input', function (e) {
        var t = e.target;
        if (t.getAttribute && t.getAttribute('data-key')) {
            var mode = t.getAttribute('data-mode'), key = t.getAttribute('data-key');
            var pair = inputs(mode, key);
            if (t.type === 'color') {
                pair[1].value = t.value; pair[1].classList.remove('is-invalid');
            } else {
                var h = hex(t.value);
                if (h) { pair[0].value = h; t.classList.remove('is-invalid'); } else { t.classList.add('is-invalid'); }
            }
        }
        render();
    });
    form.addEventListener('submit', function (e) {
        var bad = form.querySelector('.ap-hex.is-invalid');
        if (bad) { e.preventDefault(); bad.focus(); say('One of the colours is not a valid hex value like #1971c2.', true); return; }
        // normalise short values (#fff) before they are sent
        form.querySelectorAll('.ap-hex').forEach(function (i) { i.value = hex(i.value) || i.value; });
    });

    /* ---------- start from an existing theme ---------- */
    function load(t) {
        MODES.forEach(function (m) { setMode(m, t[m]); });
        radius.value = Math.max(0, Math.min(24, parseInt(t.radius, 10) || 0));
        if (t.font && DATA.fonts[t.font]) { font.value = t.font; }
        render();
    }
    document.getElementById('ap-copy').addEventListener('click', function () {
        var t = DATA.themes[document.getElementById('ap-from').value];
        if (t) { load(t); say('Colours copied. Change what you like, then press Save.', false); }
    });

    /* ---------- export / import (theme.json) ---------- */
    document.getElementById('ap-export').addEventListener('click', function () {
        var out = { name: 'My theme', author: '', version: '1.0', description: '', light: readMode('light'), dark: readMode('dark'), radius: parseInt(radius.value, 10), font: font.value };
        var blob = new Blob([JSON.stringify(out, null, 2) + '\n'], { type: 'application/json' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'theme.json';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
        say('Saved as theme.json. Put it in its own folder under themes/ (e.g. themes/my-theme/theme.json) and edit the name inside.', false);
    });
    document.getElementById('ap-import').addEventListener('change', function (e) {
        var f = e.target.files && e.target.files[0];
        e.target.value = '';
        if (!f) { return; }
        if (f.size > 8192) { say('That file is too big to be a theme.json.', true); return; }
        var rd = new FileReader();
        rd.onload = function () {
            var d;
            try { d = JSON.parse(String(rd.result)); } catch (err) { say('That file is not valid JSON.', true); return; }
            if (!d || typeof d !== 'object' || !d.light || typeof d.light !== 'object') { say('That file has no "light" colours, so it is not a theme.json.', true); return; }
            var t = { light: {}, dark: {}, radius: d.radius, font: d.font };
            var base = DATA.themes.echelon;
            MODES.forEach(function (m) {
                var src = d[m] && typeof d[m] === 'object' ? d[m] : (m === 'dark' ? null : {});
                KEYS.forEach(function (k) {
                    t[m][k] = hex(src && src[k]) || (src === null && k === 'accent' ? mix(hex(d.light.accent) || base.light.accent, '#ffffff', 0.22) : base[m][k]);
                });
            });
            load(t);
            say('Imported. Check the preview, then press Save custom theme.', false);
        };
        rd.readAsText(f);
    });

    render();
})();
