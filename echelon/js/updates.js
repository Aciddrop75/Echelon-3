/* Settings > Updates */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var msg = $('upd-msg'), check = $('upd-check'), install = $('upd-install'), notice = $('upd-notice');
    var busy = false;

    function post(fields) {
        return fetch(window.ECH.path + 'actions/updates.php', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-Token': window.ECH.csrf, 'Accept': 'application/json' },
            body: new URLSearchParams(fields)
        }).then(function (r) { return r.json(); });
    }
    function show(kind, text, spin) {
        msg.className = 'alert alert-' + kind;
        msg.textContent = text;
        if (spin) {
            var i = document.createElement('i');
            i.className = 'fas fa-spinner fa-spin mr-2';
            msg.prepend(i);
        }
        msg.hidden = false;
    }
    function setBusy(on) {
        busy = on;
        check.disabled = on;
        if (install) { install.disabled = on; }
    }
    function fail(text) { setBusy(false); show('danger', text); }
    function reload(delay) { busy = false; setTimeout(function () { window.location.reload(); }, delay); }

    check.addEventListener('click', function () {
        setBusy(true);
        show('info', 'Asking GitHub for the newest version ...', true);
        post({ t: 'check' }).then(function (d) {
            if (d.ok) { reload(0); } else { fail(d.error); }
        }).catch(function () { fail('The server did not answer. Try again.'); });
    });

    /* A web server or proxy may cut a long request off while the update carries on: ask how it went instead. */
    function follow(since, tries) {
        setTimeout(function () {
            post({ t: 'status' }).then(function (d) {
                if (d.running && tries > 0) { follow(since, tries - 1); return; }
                if (d.error && d.at > since) { fail(d.error); return; }
                reload(0);
            }).catch(function () {
                if (tries > 0) { follow(since, tries - 1); } else { fail('The server does not answer. Reload the page to see which version is installed.'); }
            });
        }, 3000);
    }

    if (install) {
        install.addEventListener('click', function () {
            var v = install.dataset.version, repair = install.dataset.repair === '1';
            if (!window.confirm(repair ? 'Write the program files of ' + v + ' again?' : 'Update Echelon to ' + v + ' now?')) { return; }
            setBusy(true);
            show('info', 'Downloading and installing ' + v + '. This can take a minute; keep this page open.', true);
            post({ t: 'status' }).then(function (s) {
                return post({ t: 'install', repair: repair ? '1' : '0' }).then(function (d) {
                    if (!d.ok) { fail(d.error); return; }
                    show('success', d.written || d.removed ? 'Echelon is now ' + d.version + '. Reloading ...' : 'There was nothing to update. Reloading ...');
                    reload(1500);
                }, function () { follow(s.at, 200); });
            }).catch(function () { fail('The server did not answer. Try again.'); });
        });
        window.addEventListener('beforeunload', function (e) { if (busy) { e.preventDefault(); } });
    }

    notice.addEventListener('change', function () {
        post({ t: 'notice', on: notice.checked ? '1' : '0' }).then(function (d) {
            if (!d.ok) { throw new Error(d.error); }
        }).catch(function () { notice.checked = !notice.checked; show('danger', 'That could not be saved. Reload the page and try again.'); });
    });
})();
