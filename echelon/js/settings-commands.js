/* Settings > Commands Page */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var game = JSON.parse($('cs-data').textContent).game;
    var PORTS = { ftps: '21', ftp: '21', sftp: '22' };

    function show(el, kind, text, link) {
        el.className = 'alert mt-3 mb-0 alert-' + kind;
        el.textContent = text;
        if (link) {
            var a = document.createElement('a');
            a.href = link; a.textContent = link; a.target = '_blank'; a.rel = 'noopener';
            el.append(' ', a);
        }
        el.hidden = false;
    }
    /* Sends one request; the button is off and says so until the answer is there */
    function send(button, msg, wait, fields) {
        button.disabled = true;
        show(msg, 'info', wait);
        return fetch(window.ECH.path + 'actions/commands.php?game=' + game, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-Token': window.ECH.csrf, 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(fields)
        }).then(function (r) { return r.json(); }).catch(function () {
            return { ok: false, error: 'The server did not answer. Try again.' };
        }).then(function (d) {
            button.disabled = false;
            if (!d.ok) { show(msg, 'danger', d.error); }
            return d;
        });
    }
    /* What is typed but not saved yet in the sections other than the bot's list (compared with how the page was loaded) */
    function unsaved() {
        return Array.prototype.some.call(document.querySelectorAll('#cs-page input, #cs-page select, #cs-page textarea, #cs-dest input'), function (f) {
            if (f.type === 'checkbox' || f.type === 'radio') { return f.checked !== f.defaultChecked; }
            if (f.tagName === 'SELECT') { return !f.options[f.selectedIndex].defaultSelected; }
            return f.value !== f.defaultValue;
        });
    }

    /* 1. the bot's list */
    var smsg = $('cs-source-msg'), read = $('cs-read'), pick = $('cs-pick');
    function gotList(d) {
        if (!d.ok) { return; }
        show(smsg, 'success', d.count + ' commands read.');
        $('cs-publish').disabled = false;
        if (!unsaved()) { setTimeout(function () { window.location.reload(); }, 900); }
    }
    function readFile() {
        if (read.disabled) { return; }
        send(read, smsg, 'Reading ...', { t: 'src_file', path: $('cs-path').value }).then(gotList);
    }
    read.addEventListener('click', readFile);
    document.querySelectorAll('.cs-found').forEach(function (b) {
        b.addEventListener('click', function () { $('cs-path').value = b.dataset.path; readFile(); });
    });
    pick.addEventListener('change', function () {
        if (!pick.files.length) { return; }
        if (pick.files[0].size > 5242880) { show(smsg, 'danger', 'That file is too large to be a command list.'); return; }
        pick.files[0].text().then(function (text) {
            send(pick, smsg, 'Reading ...', { t: 'src_text', text: text }).then(gotList);
        });
    });

    /* 2. what players see */
    $('cs-page-save').addEventListener('click', function () {
        send(this, $('cs-page-msg'), 'Saving ...', {
            t: 'page', title: $('cs-title').value, intro: $('cs-intro').value, max: $('cs-max').value, public: $('cs-public').checked
        }).then(function (d) { if (d.ok) { show($('cs-page-msg'), 'success', 'Saved.'); } });
    });

    /* 3. the website: only the questions that belong to the chosen way */
    var ways = document.querySelectorAll('input[name=cs-how]'), dmsg = $('cs-dest-msg');
    function how() { var c = document.querySelector('input[name=cs-how]:checked'); return c ? c.value : ''; }
    function paint() {
        var h = how();
        $('cs-fields').hidden = !h;
        document.querySelectorAll('#cs-fields [data-for]').forEach(function (el) { el.hidden = el.dataset.for.split(' ').indexOf(h) === -1; });
        $('cs-dir').placeholder = h === 'folder' ? '/var/www/html' : 'public_html';
        $('cs-port').placeholder = PORTS[h] || '';
    }
    ways.forEach(function (w) {
        w.addEventListener('change', function () {
            var p = $('cs-port');
            if (p.value === '21' || p.value === '22') { p.value = ''; } // a usual port of the way chosen before
            paint();
        });
    });
    paint();

    function site(t) {
        return {
            t: t, how: how(), host: $('cs-host').value, port: $('cs-port').value, user: $('cs-user').value, pass: $('cs-pass').value,
            dir: $('cs-dir').value, file: $('cs-file').value, url: $('cs-url').value, anycert: $('cs-anycert').checked,
            forget_key: !!($('cs-forget') && $('cs-forget').checked)
        };
    }
    $('cs-check').addEventListener('click', function () {
        send(this, dmsg, 'Connecting ...', site('check')).then(function (d) {
            if (!d.ok) { return; }
            var name = $('cs-file').value;
            show(dmsg, 'success', 'It works, and the settings are saved. ' + (!d.exists ? name + ' is not there yet; Publish now creates it.'
                : d.ours ? 'Publish now replaces the ' + name + ' that Echelon made before.'
                    : 'There is already a file named ' + name + ' that Echelon did not make. Choose another name unless you want to replace it.'));
        });
    });
    function publish(replace) {
        var f = site('publish');
        f.replace = replace;
        send($('cs-publish'), dmsg, 'Publishing ...', f).then(function (d) {
            if (d.replace) {
                if (window.confirm(d.error)) { publish(true); } else { show(dmsg, 'info', 'Nothing was changed on your website. Choose another name for the page, or publish again to replace the file.'); }
                return;
            }
            if (!d.ok) { return; }
            if ($('cs-forget')) { $('cs-forget').checked = false; }
            if (d.warning) { show(dmsg, 'warning', 'The page was uploaded. ' + d.warning, d.url); return; }
            show(dmsg, 'success', d.url ? 'Published. Players can open it at' : 'Published.', d.url);
        });
    }
    $('cs-publish').addEventListener('click', function () { publish(false); });
})();
