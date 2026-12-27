/**
 * Saint Porphyrius - the premium look: the two small touches CSS cannot do.
 * Loaded only while that look is showing. Nothing here is needed to read or
 * use a screen; if it fails, the page is simply still.
 */
(function () {
    'use strict';

    // The opening motion belongs to the opening only: after it, anything the page
    // shows later (a tab, a dialog) must appear at once.
    window.setTimeout(function () {
        if (document.body) { document.body.classList.add('pm-settled'); }
    }, 900);

    var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // The header gains a hairline and a shadow once the page has moved under it.
    var header = document.querySelector('.sp-unified-header');
    if (header) {
        var ticking = false;
        var mark = function () {
            ticking = false;
            header.classList.toggle('pm-scrolled', (window.pageYOffset || document.documentElement.scrollTop || 0) > 6);
        };
        window.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; window.requestAnimationFrame(mark); }
        }, { passive: true });
        mark();
    }

    // The big numbers count up to their value. Only plain whole numbers, and the
    // real text is put back exactly at the end.
    if (calm || !window.requestAnimationFrame) { return; }

    var nodes = document.querySelectorAll('.sp-hero-points-number, .sp-hero-stat-value, .sp-stats-row .sp-stat-value');
    Array.prototype.forEach.call(nodes, function (node) {
        if (node.children.length) { return; }
        var text = node.textContent;
        var match = /^(\s*)(\d{2,6})(\s*)$/.exec(text);
        if (!match) { return; }
        var target = parseInt(match[2], 10);
        var start = null;
        var length = 700;
        node.style.fontVariantNumeric = 'tabular-nums';
        var step = function (now) {
            if (start === null) { start = now; }
            var t = Math.min(1, (now - start) / length);
            var eased = 1 - Math.pow(1 - t, 3);
            if (t < 1) {
                node.textContent = match[1] + Math.round(target * eased) + match[3];
                window.requestAnimationFrame(step);
            } else {
                node.textContent = text;
            }
        };
        node.textContent = match[1] + '0' + match[3];
        window.requestAnimationFrame(step);
        // Whatever happens to the frames, the true value is back within a second.
        window.setTimeout(function () { node.textContent = text; }, length + 400);
    });
})();
