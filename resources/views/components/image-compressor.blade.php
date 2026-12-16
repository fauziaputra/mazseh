{{-- Kompresi foto client-side berbasis event delegation agar tetap aktif melewati <x-instant-navigation />. Letakkan sebelum <x-instant-navigation /> tanpa tag <style>. --}}
<script>
(function () {
    if (
        typeof DataTransfer === 'undefined' ||
        typeof HTMLCanvasElement === 'undefined' ||
        typeof HTMLCanvasElement.prototype.toBlob !== 'function'
    ) {
        return;
    }

    const DEFAULT_MAX_DIMENSION = 1600;
    const DEFAULT_QUALITY = 0.82;
    const DEFAULT_MAX_BYTES = 3 * 1024 * 1024;
    const SKIP_WEBP_BYTES = 350 * 1024;

    const pendingByForm = new WeakMap();
    const tokenByInput = new WeakMap();

    function formatBytes(bytes) {
        if (bytes >= 1024 * 1024) {
            return (bytes / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB';
        }
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function formatLabel(mime) {
        if (mime === 'image/webp') return 'WebP';
        if (mime === 'image/jpeg') return 'JPG';
        if (mime === 'image/png') return 'PNG';
        return 'gambar';
    }

    function extensionForMime(mime) {
        if (mime === 'image/webp') return '.webp';
        if (mime === 'image/jpeg') return '.jpg';
        if (mime === 'image/png') return '.png';
        return '';
    }

    function getStatusElement(input) {
        const next = input.nextElementSibling;
        if (next && next.classList.contains('compress-status')) {
            return next;
        }
        const status = document.createElement('span');
        status.className = 'compress-status';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        input.insertAdjacentElement('afterend', status);
        return status;
    }

    function setStatus(input, message, tone) {
        const status = getStatusElement(input);
        status.textContent = message;
        status.className = 'compress-status' + (tone ? ' is-' + tone : '');
    }

    function clearStatus(input) {
        const next = input.nextElementSibling;
        if (next && next.classList.contains('compress-status')) {
            next.textContent = '';
            next.className = 'compress-status';
        }
    }

    function lockFormSubmit(form) {
        if (!form) return;
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(btn => {
            if (!btn.disabled) {
                btn.disabled = true;
                btn.dataset.compressDisabled = 'true';
            }
        });
    }

    function unlockFormSubmit(form) {
        if (!form) return;
        form.querySelectorAll('[data-compress-disabled="true"]').forEach(btn => {
            btn.disabled = false;
            delete btn.dataset.compressDisabled;
        });
    }

    function trackFormPromise(form, promise) {
        if (!form) return;
        let set = pendingByForm.get(form);
        if (!set) {
            set = new Set();
            pendingByForm.set(form, set);
        }
        set.add(promise);
        lockFormSubmit(form);

        promise.finally(() => {
            set.delete(promise);
            if (set.size === 0) {
                unlockFormSubmit(form);
            }
        });
    }

    async function decodeImage(file) {
        if (typeof createImageBitmap === 'function') {
            try {
                const bitmap = await createImageBitmap(file);
                return {
                    source: bitmap,
                    width: bitmap.width,
                    height: bitmap.height,
                    cleanup: () => {
                        if (typeof bitmap.close === 'function') bitmap.close();
                    },
                };
            } catch (_) {
                // Fallback ke HTMLImageElement bila createImageBitmap gagal
            }
        }

        const objectUrl = URL.createObjectURL(file);
        try {
            const img = await new Promise((resolve, reject) => {
                const el = new Image();
                el.onload = () => resolve(el);
                el.onerror = () => reject(new Error('Gagal membaca gambar.'));
                el.src = objectUrl;
            });

            return {
                source: img,
                width: img.naturalWidth || img.width,
                height: img.naturalHeight || img.height,
                cleanup: () => URL.revokeObjectURL(objectUrl),
            };
        } catch (error) {
            URL.revokeObjectURL(objectUrl);
            throw error;
        }
    }

    function canvasToBlob(canvas, mime, quality) {
        return new Promise(resolve => {
            canvas.toBlob(blob => resolve(blob), mime, quality);
        });
    }

    async function renderToBlob(source, srcWidth, srcHeight, maxDim, quality, preserveAlpha) {
        const scale = Math.min(1, maxDim / Math.max(srcWidth, srcHeight));
        const targetWidth = Math.max(1, Math.round(srcWidth * scale));
        const targetHeight = Math.max(1, Math.round(srcHeight * scale));

        const canvas = document.createElement('canvas');
        canvas.width = targetWidth;
        canvas.height = targetHeight;

        const ctx = canvas.getContext('2d');
        if (!ctx) return null;

        ctx.clearRect(0, 0, targetWidth, targetHeight);
        ctx.drawImage(source, 0, 0, targetWidth, targetHeight);

        const webpBlob = await canvasToBlob(canvas, 'image/webp', quality);
        if (webpBlob && webpBlob.type === 'image/webp') {
            return webpBlob;
        }

        if (preserveAlpha) {
            return canvasToBlob(canvas, 'image/png');
        }

        ctx.save();
        ctx.globalCompositeOperation = 'destination-over';
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, targetWidth, targetHeight);
        ctx.restore();

        return canvasToBlob(canvas, 'image/jpeg', quality);
    }

    async function compressInputFile(input, file, token) {
        const maxDimension = Math.max(100, parseInt(input.dataset.maxDimension || '', 10) || DEFAULT_MAX_DIMENSION);
        const parsedQuality = parseFloat(input.dataset.quality || '');
        const quality = Number.isFinite(parsedQuality) && parsedQuality > 0 && parsedQuality <= 1 ? parsedQuality : DEFAULT_QUALITY;
        const maxBytes = Math.max(100 * 1024, parseInt(input.dataset.maxBytes || '', 10) || DEFAULT_MAX_BYTES);
        const preserveAlpha = input.dataset.preserveAlpha === 'true';

        setStatus(input, 'Mengompresi foto...', '');

        let decoded = null;
        try {
            decoded = await decodeImage(file);
            if (token !== tokenByInput.get(input)) return;

            const withinDimension = decoded.width <= maxDimension && decoded.height <= maxDimension;

            if (file.type === 'image/webp' && withinDimension && file.size <= SKIP_WEBP_BYTES) {
                input.setCustomValidity('');
                setStatus(input, 'Foto siap diunggah (' + formatBytes(file.size) + ')', 'success');
                return;
            }

            let blob = await renderToBlob(decoded.source, decoded.width, decoded.height, maxDimension, quality, preserveAlpha);
            if (token !== tokenByInput.get(input)) return;

            if (blob && blob.size > maxBytes) {
                const retryDim = Math.max(400, Math.round(maxDimension * 0.8));
                const retryQuality = Math.max(0.65, Number((quality - 0.15).toFixed(2)));
                blob = await renderToBlob(decoded.source, decoded.width, decoded.height, retryDim, retryQuality, preserveAlpha);
                if (token !== tokenByInput.get(input)) return;
            }

            if (!blob) {
                if (file.size > maxBytes) {
                    const msg = 'Ukuran foto melebihi ' + formatBytes(maxBytes) + '. Pilih foto yang lebih kecil.';
                    input.setCustomValidity(msg);
                    setStatus(input, msg, 'error');
                } else {
                    input.setCustomValidity('');
                    setStatus(input, 'Foto siap diunggah (' + formatBytes(file.size) + ')', 'success');
                }
                return;
            }

            if (blob.size >= file.size && withinDimension && file.size <= maxBytes) {
                input.setCustomValidity('');
                setStatus(input, 'Foto siap diunggah (' + formatBytes(file.size) + ')', 'success');
                return;
            }

            if (blob.size > maxBytes) {
                const msg = 'Ukuran foto masih melebihi ' + formatBytes(maxBytes) + ' setelah dikompresi. Pilih foto yang lebih kecil.';
                input.setCustomValidity(msg);
                setStatus(input, msg, 'error');
                return;
            }

            const ext = extensionForMime(blob.type);
            const baseName = file.name.replace(/\.[^.]+$/, '') || 'foto';
            const compressedFile = new File([blob], baseName + ext, {
                type: blob.type,
                lastModified: Date.now(),
            });

            const transfer = new DataTransfer();
            transfer.items.add(compressedFile);
            input.files = transfer.files;

            input.setCustomValidity('');
            setStatus(
                input,
                'Foto dikompresi: ' + formatBytes(file.size) + ' \u2192 ' + formatBytes(compressedFile.size) + ' (' + formatLabel(blob.type) + ')',
                'success'
            );
        } catch (_) {
            if (token !== tokenByInput.get(input)) return;
            if (file.size > maxBytes) {
                const msg = 'Foto gagal dikompresi dan melebihi ' + formatBytes(maxBytes) + '. Pilih foto yang lebih kecil.';
                input.setCustomValidity(msg);
                setStatus(input, msg, 'error');
            } else {
                input.setCustomValidity('');
                setStatus(input, 'Foto siap diunggah (' + formatBytes(file.size) + ')', 'success');
            }
        } finally {
            if (decoded && typeof decoded.cleanup === 'function') {
                decoded.cleanup();
            }
        }
    }

    document.addEventListener('change', event => {
        const input = event.target instanceof Element
            ? event.target.closest('input[type="file"][data-compress-image]')
            : null;
        if (!input) return;

        input.setCustomValidity('');

        if (!input.files || input.files.length === 0) {
            clearStatus(input);
            return;
        }

        const file = input.files[0];
        if (!file.type || !file.type.startsWith('image/') || file.type === 'image/gif' || file.type === 'image/svg+xml') {
            clearStatus(input);
            return;
        }

        const nextToken = (tokenByInput.get(input) || 0) + 1;
        tokenByInput.set(input, nextToken);

        const task = compressInputFile(input, file, nextToken);
        trackFormPromise(input.form, task);
    });

    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        const set = pendingByForm.get(form);
        if (!set || set.size === 0) return;

        event.preventDefault();
        Promise.allSettled([...set]).then(() => {
            if (!form.isConnected) return;
            if (typeof form.reportValidity === 'function' && !form.reportValidity()) return;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    });
})();
</script>
