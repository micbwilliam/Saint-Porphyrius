/**
 * Saint Porphyrius - Seasonal celebration (Christmas & New Year)
 *
 * - Snow: one small canvas, a few dozen flakes, paused when the tab is hidden
 *   and never started when the device asks for reduced motion.
 * - Feast gifts: opening a gift card credits the points (once) and celebrates.
 */
(function () {
    'use strict';

    var config = window.spSeasonal || {};
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ------------------------------------------------------------------ snow */

    function startSnow() {
        if (!config.snow || reduceMotion || document.querySelector('.sp-snow-canvas')) {
            return;
        }

        var canvas = document.createElement('canvas');
        canvas.className = 'sp-snow-canvas';
        canvas.setAttribute('aria-hidden', 'true');
        document.body.appendChild(canvas);

        var ctx = canvas.getContext('2d');
        if (!ctx) {
            canvas.parentNode.removeChild(canvas);
            return;
        }

        var dpr = Math.min(window.devicePixelRatio || 1, 1.5);
        var width = 0;
        var height = 0;
        var flakes = [];
        var running = false;
        var frame = null;
        var last = 0;

        function makeFlake(anywhere) {
            return {
                x: Math.random() * width,
                y: anywhere ? Math.random() * height : -10,
                r: 1 + Math.random() * 2.6,
                speed: 18 + Math.random() * 38,   // px per second
                drift: (Math.random() - 0.5) * 16,
                phase: Math.random() * Math.PI * 2,
                alpha: 0.45 + Math.random() * 0.5
            };
        }

        function resize() {
            width = window.innerWidth;
            height = window.innerHeight;
            canvas.width = Math.round(width * dpr);
            canvas.height = Math.round(height * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            // Density follows the screen, capped so a phone never pays for it.
            var wanted = Math.max(24, Math.min(70, Math.round(width * height / 14000)));
            while (flakes.length < wanted) { flakes.push(makeFlake(true)); }
            flakes.length = wanted;
        }

        function draw(now) {
            if (!running) { return; }
            frame = window.requestAnimationFrame(draw);

            // ~30 frames a second is plenty for snow and halves the work.
            var elapsed = now - last;
            if (elapsed < 32) { return; }
            last = now;
            var dt = Math.min(elapsed, 100) / 1000;

            ctx.clearRect(0, 0, width, height);

            for (var i = 0; i < flakes.length; i++) {
                var f = flakes[i];
                f.phase += dt;
                f.y += f.speed * dt;
                f.x += (f.drift + Math.sin(f.phase) * 12) * dt;

                if (f.y > height + 10 || f.x < -20 || f.x > width + 20) {
                    flakes[i] = makeFlake(false);
                    continue;
                }

                ctx.beginPath();
                ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
                // White with a cool edge, so it shows on both the red header and the light page.
                ctx.fillStyle = 'rgba(255, 255, 255, ' + f.alpha + ')';
                ctx.shadowColor = 'rgba(147, 197, 253, 0.9)';
                ctx.shadowBlur = 3;
                ctx.fill();
            }
        }

        function play() {
            if (running) { return; }
            running = true;
            last = 0;
            frame = window.requestAnimationFrame(draw);
        }

        function pause() {
            running = false;
            if (frame) { window.cancelAnimationFrame(frame); }
        }

        resize();
        play();

        window.addEventListener('resize', resize);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) { pause(); } else { play(); }
        });
    }

    /* -------------------------------------------------------------- confetti */

    function celebrate() {
        if (reduceMotion) { return; }

        var canvas = document.createElement('canvas');
        canvas.className = 'sp-celebration-canvas';
        canvas.setAttribute('aria-hidden', 'true');
        document.body.appendChild(canvas);

        var ctx = canvas.getContext('2d');
        if (!ctx) {
            canvas.parentNode.removeChild(canvas);
            return;
        }

        var width = canvas.width = window.innerWidth;
        var height = canvas.height = window.innerHeight;
        var colors = ['#DC2626', '#FCD34D', '#16A34A', '#FFFFFF', '#F59E0B', '#60A5FA'];
        var pieces = [];
        var count = Math.min(140, Math.round(width / 3));

        for (var i = 0; i < count; i++) {
            var angle = Math.random() * Math.PI * 2;
            var power = 4 + Math.random() * 9;
            pieces.push({
                x: width / 2,
                y: height * 0.42,
                vx: Math.cos(angle) * power,
                vy: Math.sin(angle) * power - 5,
                size: 5 + Math.random() * 6,
                rot: Math.random() * Math.PI,
                spin: (Math.random() - 0.5) * 0.4,
                color: colors[i % colors.length],
                round: Math.random() < 0.3
            });
        }

        var started = null;
        var duration = 2600;

        function step(now) {
            if (started === null) { started = now; }
            var t = now - started;

            ctx.clearRect(0, 0, width, height);

            for (var i = 0; i < pieces.length; i++) {
                var p = pieces[i];
                p.vy += 0.22;
                p.vx *= 0.99;
                p.x += p.vx;
                p.y += p.vy;
                p.rot += p.spin;

                ctx.save();
                ctx.globalAlpha = Math.max(0, 1 - t / duration);
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rot);
                ctx.fillStyle = p.color;
                if (p.round) {
                    ctx.beginPath();
                    ctx.arc(0, 0, p.size / 2, 0, Math.PI * 2);
                    ctx.fill();
                } else {
                    ctx.fillRect(-p.size / 2, -p.size / 3, p.size, p.size / 1.5);
                }
                ctx.restore();
            }

            if (t < duration) {
                window.requestAnimationFrame(step);
            } else if (canvas.parentNode) {
                canvas.parentNode.removeChild(canvas);
            }
        }

        window.requestAnimationFrame(step);
    }

    /* ----------------------------------------------------------------- gifts */

    function showNote(card, text) {
        var note = card.querySelector('.sp-gift-note');
        if (note) {
            note.textContent = text;
            note.style.display = 'block';
        }
    }

    function markClaimed(card, points) {
        var button = card.querySelector('.sp-gift-open-btn');
        if (button) {
            var status = document.createElement('span');
            status.className = 'sp-gift-status';
            status.textContent = (config.strings && config.strings.claimed ? config.strings.claimed : '✓') +
                (points ? ' +' + points : '');
            button.parentNode.replaceChild(status, button);
        }
        card.classList.remove('is-open');
        card.classList.add('is-claimed');
    }

    function openGift(card, button) {
        if (card.getAttribute('data-busy') === '1') { return; }
        card.setAttribute('data-busy', '1');
        button.disabled = true;

        var body = new FormData();
        body.append('action', 'sp_claim_seasonal_gift');
        body.append('nonce', config.nonce || '');
        body.append('gift', card.getAttribute('data-gift') || '');

        fetch(config.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                card.removeAttribute('data-busy');

                if (!result || !result.success) {
                    var data = (result && result.data) || {};
                    if (data.code === 'already_claimed') {
                        markClaimed(card, 0);
                    } else {
                        button.disabled = false;
                    }
                    showNote(card, data.message || (config.strings && config.strings.error) || '');
                    return;
                }

                var points = parseInt(result.data.points, 10) || 0;
                var pop = card.querySelector('.sp-gift-points-pop');
                if (pop) { pop.textContent = '+' + points; }

                card.classList.add('is-opening');
                celebrate();

                // Show the new balance in the hero card straight away.
                var balance = document.querySelector('.sp-hero-points-number');
                if (balance && result.data.new_balance !== undefined) {
                    balance.textContent = result.data.new_balance;
                }

                setTimeout(function () {
                    markClaimed(card, points);
                    card.classList.remove('is-opening');
                }, 1500);
            })
            .catch(function () {
                card.removeAttribute('data-busy');
                button.disabled = false;
                showNote(card, (config.strings && config.strings.error) || '');
            });
    }

    function bindGifts() {
        document.addEventListener('click', function (event) {
            var button = event.target.closest ? event.target.closest('.sp-gift-open-btn') : null;
            if (!button) { return; }
            var card = button.closest('.sp-gift-card');
            if (card) { openGift(card, button); }
        });
    }

    function init() {
        bindGifts();
        startSnow();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
