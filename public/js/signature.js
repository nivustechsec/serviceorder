/**
 * Service Order plugin for GLPI — signature pad and "copy customer link" button.
 *
 * Markup: <div data-serviceorder-signature> with a <canvas>, a hidden <input> that receives the PNG
 * (data URL) and a button [data-serviceorder-signature-clear]. Works with finger, pen and mouse
 * (Pointer Events). The server decodes and re-encodes the PNG before storing it.
 * @license GPL-3.0-or-later
 */
(function () {
    'use strict';

    function setupPad(box) {
        if (box.dataset.ready) { return; }
        box.dataset.ready = '1';
        var canvas = box.querySelector('canvas');
        var input = box.querySelector('input[type=hidden]');
        var clear = box.querySelector('[data-serviceorder-signature-clear]');
        var ctx = canvas.getContext('2d');
        var drawing = false;
        var drawn = false;
        var last = null;

        function reset() {
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.strokeStyle = '#111827';
            ctx.lineWidth = 2.5;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            drawn = false;
            input.value = '';
        }

        function point(ev) {
            var r = canvas.getBoundingClientRect();
            return {
                x: (ev.clientX - r.left) * (canvas.width / r.width),
                y: (ev.clientY - r.top) * (canvas.height / r.height)
            };
        }

        canvas.style.touchAction = 'none';
        canvas.addEventListener('pointerdown', function (ev) {
            drawing = true;
            last = point(ev);
            canvas.setPointerCapture(ev.pointerId);
            ev.preventDefault();
        });
        canvas.addEventListener('pointermove', function (ev) {
            if (!drawing) { return; }
            var p = point(ev);
            ctx.beginPath();
            ctx.moveTo(last.x, last.y);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
            last = p;
            drawn = true;
            ev.preventDefault();
        });
        function stop() {
            if (!drawing) { return; }
            drawing = false;
            if (drawn) { input.value = canvas.toDataURL('image/png'); }
        }
        canvas.addEventListener('pointerup', stop);
        canvas.addEventListener('pointercancel', stop);
        canvas.addEventListener('pointerleave', stop);
        if (clear) {
            clear.addEventListener('click', function (ev) { ev.preventDefault(); reset(); });
        }
        reset();
    }

    function setupCopy(button) {
        if (button.dataset.ready) { return; }
        button.dataset.ready = '1';
        button.addEventListener('click', function () {
            var text = button.getAttribute('data-serviceorder-copy');
            var done = function () {
                var old = button.innerHTML;
                button.textContent = '✓';
                setTimeout(function () { button.innerHTML = old; }, 1500);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done);
            } else {
                var area = document.createElement('textarea');
                area.value = text;
                document.body.appendChild(area);
                area.select();
                document.execCommand('copy');
                document.body.removeChild(area);
                done();
            }
        });
    }

    function init() {
        document.querySelectorAll('[data-serviceorder-signature]').forEach(setupPad);
        document.querySelectorAll('[data-serviceorder-copy]').forEach(setupCopy);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    // GLPI loads tabs by AJAX: pick up pads added later.
    new MutationObserver(init).observe(document.documentElement, { childList: true, subtree: true });
})();
