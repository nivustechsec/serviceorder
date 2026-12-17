/**
 * Service Order plugin for GLPI — check-in and check-out of a visit with the position of the device.
 *
 * A submit button with [data-so-geo] gets the position before sending its form: hidden inputs latitude,
 * longitude, accuracy and geo_error (why there is no position: off, insecure, unsupported, denied,
 * unavailable, timeout). The form is always sent, with or without position. Browsers only give the
 * position on HTTPS (or localhost). data-so-geo="0" sends without asking (GPS off in the settings).
 * data-so-wait: text shown on the button while waiting.
 * @license GPL-3.0-or-later
 */
(function () {
    'use strict';

    // "On the way + WhatsApp" opens WhatsApp in a new tab: this page reloads to show "on the way".
    document.addEventListener('click', function (ev) {
        var button = ev.target.closest ? ev.target.closest('[data-so-reload]') : null;
        if (button) {
            setTimeout(function () {
                window.location.reload();
            }, 1500);
        }
    });

    function field(form, name, value) {
        var input = form.querySelector('input[name="' + name + '"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            form.appendChild(input);
        }
        input.value = value;
    }

    function send(form, error) {
        field(form, 'geo_error', error || '');
        form.dataset.soGeoDone = '1';
        form.submit();
    }

    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        var button = ev.submitter;
        if (!button || !button.hasAttribute('data-so-geo') || form.dataset.soGeoDone) {
            return;
        }
        ev.preventDefault();
        // The clicked button names the action (checkin / checkout): kept as a hidden input.
        if (button.name) {
            field(form, button.name, button.value || '1');
        }
        form.querySelectorAll('button[type=submit]').forEach(function (b) {
            b.disabled = true;
        });
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + (button.dataset.soWait || '…');
        if (button.getAttribute('data-so-geo') === '0') {
            send(form, 'off');
            return;
        }
        if (!window.isSecureContext) {
            send(form, 'insecure');
            return;
        }
        if (!navigator.geolocation) {
            send(form, 'unsupported');
            return;
        }
        var done = false;
        var timer = setTimeout(function () {
            if (!done) {
                done = true;
                send(form, 'timeout');
            }
        }, 15000);
        navigator.geolocation.getCurrentPosition(function (pos) {
            if (done) { return; }
            done = true;
            clearTimeout(timer);
            field(form, 'latitude', pos.coords.latitude);
            field(form, 'longitude', pos.coords.longitude);
            field(form, 'accuracy', Math.round(pos.coords.accuracy || 0));
            send(form, '');
        }, function (err) {
            if (done) { return; }
            done = true;
            clearTimeout(timer);
            send(form, err.code === 1 ? 'denied' : (err.code === 3 ? 'timeout' : 'unavailable'));
        }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
    });
})();
