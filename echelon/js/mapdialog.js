/* Small popup dialogs for Map Config (a nicer window.alert / window.confirm), built on Bootstrap's modal.
 *
 *   EchDialog.show({ title, html, icon, buttons: [{ label, value, kind }] }) -> Promise of the value of the button
 *   pressed (null when the popup is closed with the x, Esc or a click outside).
 *   EchDialog.alert(title, html, icon)            one OK button
 *   EchDialog.blacklisted(names)                  "This map is blacklisted on the server(s)." plus the map names
 *   EchDialog.unknownMaps(names, total)           Promise of true / false: write a mapcycle that names maps which are not in Map Config
 *   EchDialog.overwrite(items)                    Promise of true / false: replace files that are already there but do
 *                                                 not hold their map? items = [{ file, dir, why, others[] }]
 *
 * Text that comes from the server or from a map name is passed through EchDialog.esc() by the callers; `html` is
 * trusted markup. If Bootstrap's modal is not available the plain browser dialogs are used instead.
 */
(function () {
    'use strict';

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function plain(html) {
        var d = document.createElement('div');
        d.innerHTML = String(html).replace(/<br\s*\/?>/gi, '\n').replace(/<\/(p|li|div)>/gi, '\n');
        return (d.textContent || '').replace(/\n{3,}/g, '\n\n').trim();
    }

    var ICONS = { warning: 'fa-exclamation-triangle text-warning', danger: 'fa-ban text-danger', info: 'fa-info-circle text-info', question: 'fa-question-circle text-primary' };
    var queue = Promise.resolve();

    function show(opts) {
        // popups are shown one after the other, never on top of each other
        var run = function () { return reallyShow(opts); };
        queue = queue.then(run, run);
        return queue;
    }

    function reallyShow(opts) {
        var $ = window.jQuery;
        var buttons = opts.buttons && opts.buttons.length ? opts.buttons : [{ label: 'OK', value: true, kind: 'primary' }];
        if (!$ || !$.fn || !$.fn.modal) { // no Bootstrap: the browser's own dialogs
            var text = (opts.title ? opts.title + '\n\n' : '') + plain(opts.html || '');
            if (buttons.length < 2) { window.alert(text); return Promise.resolve(buttons[0].value); }
            return Promise.resolve(window.confirm(text) ? buttons[0].value : null);
        }
        return new Promise(function (resolve) {
            var id = 'echdlg-' + (++show.n);
            var icon = ICONS[opts.icon || 'info'] || ICONS.info;
            var foot = buttons.map(function (b, i) {
                var cls = b.kind === 'danger' ? 'btn-danger' : (b.kind === 'light' ? 'btn-light' : (b.kind === 'secondary' ? 'btn-outline-secondary' : 'btn-primary'));
                return '<button type="button" class="btn ' + cls + '" data-i="' + i + '">' + esc(b.label) + '</button>';
            }).join('');
            var el = document.createElement('div');
            el.className = 'modal fade';
            el.id = id;
            el.tabIndex = -1;
            el.setAttribute('role', 'dialog');
            el.setAttribute('aria-modal', 'true');
            el.setAttribute('aria-labelledby', id + '-t');
            el.innerHTML = '<div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">' +
                '<div class="modal-header"><h5 class="modal-title" id="' + id + '-t"><i class="fas ' + icon + ' mr-2"></i>' + esc(opts.title || '') + '</h5>' +
                '<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>' +
                '<div class="modal-body">' + (opts.html || '') + '</div>' +
                '<div class="modal-footer">' + foot + '</div></div></div>';
            document.body.appendChild(el);
            var answer = null;
            el.addEventListener('click', function (e) {
                var b = e.target.closest('button[data-i]');
                if (!b) { return; }
                answer = buttons[parseInt(b.dataset.i, 10)].value;
                $(el).modal('hide');
            });
            $(el).on('hidden.bs.modal', function () {
                $(el).modal('dispose');
                if (el.parentNode) { el.parentNode.removeChild(el); }
                resolve(answer);
            });
            $(el).on('shown.bs.modal', function () {
                var first = el.querySelector('.modal-footer .btn-primary, .modal-footer .btn-danger') || el.querySelector('.modal-footer .btn');
                if (first) { first.focus(); }
            });
            $(el).modal({ backdrop: true, keyboard: true, show: true });
        });
    }
    show.n = 0;

    window.EchDialog = {
        esc: esc,
        show: show,
        alert: function (title, html, icon) {
            return show({ title: title, html: html, icon: icon || 'info', buttons: [{ label: 'OK', value: true, kind: 'primary' }] });
        },
        overwrite: function (items) {
            items = items || [];
            var keeps = items.some(function (x) { return x.others && x.others.length; });
            var list = '<ul class="mb-2 mt-2">' + items.slice(0, 12).map(function (x) {
                return '<li><code>' + esc(x.file) + '</code>' + (x.dir ? ' in <code>' + esc(x.dir) + '</code>' : '') + (x.why ? ': ' + esc(x.why) : '') + '</li>';
            }).join('') + (items.length > 12 ? '<li>and ' + (items.length - 12) + ' more</li>' : '') + '</ul>';
            var html = '<p class="mb-0">' + (items.length === 1 ? 'A file with this name is already in your game folder, but it does not hold the map:' : items.length + ' files with these names are already in your game folders, but they do not hold their maps:') + '</p>' + list +
                '<p class="mb-0"><strong>Overwrite ' + (items.length === 1 ? 'it' : 'them') + ' with a fresh download?</strong>' +
                (keeps ? ' A file that holds other maps is kept next to the new one with <code>.bak</code> added to its name.' : '') + '</p>';
            return show({
                title: 'Overwrite ' + (items.length === 1 ? 'the existing file?' : 'the existing files?'), html: html, icon: 'warning',
                buttons: [{ label: 'Cancel', value: false, kind: 'light' }, { label: 'Overwrite and download', value: true, kind: 'danger' }]
            }).then(function (v) { return v === true; });
        },
        /** names: map names (plain text) a mapcycle holds that Map Config does not know; total: how many there are in all */
        unknownMaps: function (names, total) {
            names = (names || []).filter(Boolean);
            total = total || names.length;
            var list = '<ul class="mb-2 mt-2">' + names.slice(0, 15).map(function (n) { return '<li><code>' + esc(n) + '</code></li>'; }).join('') +
                (total > 15 ? '<li>and ' + (total - 15) + ' more</li>' : '') + '</ul>';
            var html = '<p class="mb-0">' + (total === 1 ? 'This map is not in Map Config:' : total + ' maps are not in Map Config:') + '</p>' + list +
                '<p class="mb-2">A name that is spelled wrong, or a map that was removed, can stop the game server from changing to the next map. Add the map to Map Config first, or take it out of the text.</p>' +
                '<p class="mb-0"><strong>Write the mapcycle anyway?</strong></p>';
            return show({
                title: total === 1 ? 'Map not in Map Config' : 'Maps not in Map Config', html: html, icon: 'warning',
                buttons: [{ label: 'Cancel', value: false, kind: 'light' }, { label: 'Write anyway', value: true, kind: 'danger' }]
            }).then(function (v) { return v === true; });
        },
        /** names: map names (plain text) that were refused because they are blacklisted */
        blacklisted: function (names) {
            names = (names || []).filter(Boolean);
            var text = esc(window.MAP_BL_TEXT || 'This map is blacklisted on the server(s).');
            var list = '';
            if (names.length) {
                list = '<ul class="mb-0 mt-2">' + names.slice(0, 15).map(function (n) { return '<li><code>' + esc(n) + '</code></li>'; }).join('') +
                    (names.length > 15 ? '<li>and ' + (names.length - 15) + ' more</li>' : '') + '</ul>';
            }
            var html = '<p class="mb-0">' + text + '</p>' + list;
            return show({ title: names.length > 1 ? 'Maps are blacklisted' : 'Map is blacklisted', html: html, icon: 'danger', buttons: [{ label: 'OK', value: true, kind: 'primary' }] });
        }
    };
})();
