/* Search and level filter of the bot command list (also copied into the published page) */
(function () {
    'use strict';
    var search = document.getElementById('cmd-search'), level = document.getElementById('cmd-level');
    var count = document.getElementById('cmd-count'), none = document.getElementById('cmd-none');
    if (!search || !level) { return; }
    var groups = Array.prototype.map.call(document.querySelectorAll('.cmd-group'), function (g) {
        return { el: g, rows: Array.prototype.map.call(g.querySelectorAll('li'), function (li) {
            return { el: li, min: +li.dataset.min, max: +li.dataset.max, text: li.textContent.toLowerCase() };
        }) };
    });
    function filter() {
        var words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
        var lv = level.value === '' ? null : +level.value, total = 0;
        groups.forEach(function (g) {
            var shown = 0;
            g.rows.forEach(function (r) {
                var ok = (lv === null || (r.min <= lv && lv <= r.max)) && words.every(function (w) { return r.text.indexOf(w) !== -1; });
                r.el.hidden = !ok;
                if (ok) { shown++; }
            });
            g.el.hidden = !shown;
            total += shown;
        });
        count.textContent = total + (total === 1 ? ' command' : ' commands');
        none.hidden = total > 0;
    }
    search.addEventListener('input', filter);
    level.addEventListener('change', filter);
    filter(); // the browser may have kept the last search
})();
