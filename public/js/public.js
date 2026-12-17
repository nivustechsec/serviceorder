/**
 * Service Order plugin for GLPI - customer page: countdown to ask for a new access code.
 * Without JavaScript the page shows the waiting time and the button appears after a reload.
 * @license GPL-3.0-or-later
 */
(function () {
    'use strict';
    document.querySelectorAll('[data-so-wait]').forEach(function (box) {
        var left = parseInt(box.getAttribute('data-so-wait'), 10) || 0;
        var count = box.querySelector('[data-so-count]');
        var button = document.querySelector('[data-so-wait-button]');
        var timer = setInterval(function () {
            left -= 1;
            if (count) {
                count.textContent = String(Math.max(left, 0));
            }
            if (left <= 0) {
                clearInterval(timer);
                box.hidden = true;
                if (button) {
                    button.hidden = false;
                }
            }
        }, 1000);
    });
})();
