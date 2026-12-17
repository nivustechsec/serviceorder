/**
 * Service Order plugin for GLPI - photos tab: preview, reduction in the browser and upload.
 * Phones take 4-12 MB pictures; they are reduced to at most 1600 px (JPEG) before sending,
 * which saves mobile data and stays below the upload limit of PHP. Without JavaScript the form
 * is posted as is and the server reduces the images.
 * @license GPL-3.0-or-later
 */
(function () {
    'use strict';

    var MAX_SIDE = 1600;
    var QUALITY = 0.85;

    function reduce(file) {
        return new Promise(function (resolve) {
            if (!/^image\//.test(file.type) || typeof createImageBitmap !== 'function') {
                resolve(file);
                return;
            }
            // imageOrientation from-image: the EXIF rotation of phone pictures is applied.
            createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bitmap) {
                var ratio = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
                var canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * ratio);
                canvas.height = Math.round(bitmap.height * ratio);
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(function (blob) {
                    resolve(blob ? new File([blob], (file.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file);
                }, 'image/jpeg', QUALITY);
            }).catch(function () { resolve(file); });
        });
    }

    function init(form) {
        if (form.dataset.soReady) {
            return;
        }
        form.dataset.soReady = '1';
        var inputs = form.querySelectorAll('[data-so-photo-input]');
        var preview = form.querySelector('[data-so-photo-preview]');
        var submit = form.querySelector('[data-so-photo-submit]');
        var errorBox = form.querySelector('[data-so-photo-error]');
        var chosen = [];

        function render() {
            preview.innerHTML = '';
            chosen.forEach(function (file, index) {
                var item = document.createElement('div');
                item.className = 'so-photo-chip';
                var img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.alt = '';
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'btn-close';
                remove.setAttribute('aria-label', 'x');
                remove.addEventListener('click', function () {
                    chosen.splice(index, 1);
                    render();
                });
                item.appendChild(img);
                item.appendChild(remove);
                preview.appendChild(item);
            });
            submit.disabled = chosen.length === 0;
        }

        inputs.forEach(function (input) {
            input.addEventListener('change', function () {
                Array.prototype.forEach.call(input.files, function (file) {
                    chosen.push(file);
                });
                input.value = '';
                render();
            });
        });

        form.addEventListener('submit', function (event) {
            if (!window.fetch || !window.FormData || chosen.length === 0) {
                return;
            }
            event.preventDefault();
            submit.disabled = true;
            var label = submit.innerHTML;
            submit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + chosen.length;
            Promise.all(chosen.map(reduce)).then(function (files) {
                var data = new FormData(form);
                data.delete('photos[]');
                data.delete('camera[]');
                files.forEach(function (file) {
                    data.append('photos[]', file, file.name);
                });
                return fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' });
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }
                window.location.reload();
            }).catch(function (error) {
                errorBox.textContent = errorBox.dataset.message || ('Erro ' + error.message);
                errorBox.classList.remove('d-none');
                submit.innerHTML = label;
                submit.disabled = false;
            });
        });
    }

    function scan() {
        document.querySelectorAll('[data-so-photo-upload]').forEach(init);
    }
    scan();
    if (window.MutationObserver && !window.soPhotosObserver) {
        window.soPhotosObserver = true;
        new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
    }
})();
