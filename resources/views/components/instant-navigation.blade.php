{{--
    Pindah halaman tanpa memuat ulang browser, dipakai layout publik dan panel staf.
    - Elemen ber-atribut data-swap ditukar dengan versi dari halaman tujuan.
    - Script halaman (@push('scripts')) dijalankan ulang tiap kunjungan, jadi bungkus dengan IIFE
      dan jangan menunggu DOMContentLoaded.
    - Tambahkan data-preload pada link ke halaman statis (misalnya login dan daftar) agar disiapkan sejak awal.
    - Tambahkan data-keep-scroll pada link filter agar posisi gulir tidak kembali ke atas.
    - Tambahkan data-full-load pada link yang harus dibuka biasa (unduhan, kuitansi beda layout).
--}}
<script>
(function () {
    const PREFETCH_MAX_AGE = 5000;
    const PRELOAD_MAX_AGE = 300000;
    const HOVER_DELAY = 60;
    const MAX_SNAPSHOTS = 30;
    const PANEL_PATH = /^\/(admin|kasir|pengaturan)(\/|$)/;
    const MEMBER_PATH = /^\/(orders|checkout|profile|notifikasi)(\/|$)/;
    const isGuest = @json(Auth::guest());
    const layoutName = document.body.dataset.layout;
    const prefersReducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

    const snapshots = new Map();
    const prefetches = new Map();
    const preloads = new Map();
    const scrollPositions = new Map();
    let currentUrl = pageKey(location.href);
    let visitId = 0;
    let hoverTimer = 0;
    let isPrefetching = false;
    let isLeaving = false;
    let hasUnsavedInput = false;

    remember(currentUrl, document.documentElement.outerHTML, document);
    // Halaman statis pertama langsung dipakai ulang tanpa diminta lagi ke server.
    if (document.querySelector('[data-static]') && snapshots.has(currentUrl)) {
        preloads.set(currentUrl, { request: Promise.resolve({ html: snapshots.get(currentUrl), url: currentUrl }), startedAt: Date.now() });
    }
    revealActiveItems();
    document.fonts?.ready.then(revealActiveItems);

    function pageKey(href) {
        const url = new URL(href, location.href);
        return url.origin + url.pathname + url.search;
    }

    /** Halaman dengan pesan sekali tampil (sukses, gagal, validasi) tidak disimpan. */
    function remember(url, html, page) {
        snapshots.delete(url);
        if (page.querySelector('[data-flash]')) return;
        snapshots.set(url, html);
        if (snapshots.size > MAX_SNAPSHOTS) snapshots.delete(snapshots.keys().next().value);
    }

    function isSameLayout(url) {
        return url.origin === location.origin && PANEL_PATH.test(url.pathname) === (layoutName === 'staff');
    }

    function instantLink(target) {
        const link = target instanceof Element ? target.closest('a[href]') : null;
        if (!link || link.target || link.hash || link.hasAttribute('download') || link.hasAttribute('data-full-load')) return null;
        return isSameLayout(link) ? link : null;
    }

    function stylesheets(page) {
        return [...page.querySelectorAll('link[rel=stylesheet]')].map(link => link.getAttribute('href')).join();
    }

    async function requestPage(url, headers = {}) {
        const response = await fetch(url, { headers: { Accept: 'text/html', ...headers }, credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok || !(response.headers.get('Content-Type') || '').includes('text/html')) {
            throw new Error('Halaman perlu dimuat penuh');
        }
        return { html: await response.text(), url: pageKey(response.url) };
    }

    function isFresh(entry, maxAge = PREFETCH_MAX_AGE) {
        return entry && Date.now() - entry.startedAt < maxAge;
    }

    /** Siapkan halaman statis di belakang layar, satu per satu agar tidak membebani server. */
    async function preloadStaticPages() {
        const urls = [...document.querySelectorAll('a[data-preload]')].filter(instantLink).map(link => pageKey(link.href));
        for (const url of new Set(urls)) {
            if (isLeaving || url === currentUrl || isFresh(preloads.get(url), PRELOAD_MAX_AGE)) continue;
            const request = requestPage(url, { Purpose: 'prefetch' });
            preloads.set(url, { request, startedAt: Date.now() });
            await request.catch(() => preloads.delete(url));
        }
    }

    function prefetch(link) {
        const url = pageKey(link.href);
        if (isPrefetching || isLeaving || url === currentUrl || isFresh(prefetches.get(url)) || isFresh(preloads.get(url), PRELOAD_MAX_AGE)) return;
        // Tamu yang baru menyentuh link khusus anggota jangan sampai mengubah tujuan setelah login.
        if (isGuest && MEMBER_PATH.test(link.pathname)) return;

        isPrefetching = true;
        const request = requestPage(url, { Purpose: 'prefetch' });
        request.catch(() => prefetches.delete(url)).finally(() => { isPrefetching = false; });
        prefetches.set(url, { request, startedAt: Date.now() });
    }

    function takeFreshPage(url) {
        const preload = preloads.get(url);
        if (isFresh(preload, PRELOAD_MAX_AGE)) return preload.request;

        const entry = prefetches.get(url);
        prefetches.clear();
        return isFresh(entry) ? entry.request : requestPage(url);
    }

    /**
     * Tukar isi halaman. Dengan animate, pergantian dibungkus View Transition agar konten
     * memudar halus (gaya animasinya di mazseh.css); onSwap dijalankan bersamaan dengan penukaran.
     */
    async function swapPage(html, { animate = false, onSwap = null } = {}) {
        const page = new DOMParser().parseFromString(html, 'text/html');
        if (page.body.dataset.layout !== layoutName || page.querySelector('style, #main script') || document.querySelector('head style') || stylesheets(page) !== stylesheets(document)) {
            return null;
        }

        const update = () => {
            const sidebarScroll = document.querySelector('.sidebar-nav')?.scrollTop;
            document.querySelectorAll('[data-swap]').forEach(current => {
                const next = page.querySelector(`[data-swap="${current.dataset.swap}"]`);
                if (next) current.replaceWith(document.importNode(next, true));
            });
            if (sidebarScroll) document.querySelector('.sidebar-nav').scrollTop = sidebarScroll;
            document.title = page.title;
            onSwap?.();
            revealActiveItems();
        };

        if (!animate || !document.startViewTransition || prefersReducedMotion.matches) {
            update();
            return page;
        }
        const transition = document.startViewTransition(update);
        transition.ready.catch(() => {});
        await transition.updateCallbackDone;
        return page;
    }

    function runPageScripts() {
        document.querySelectorAll('#page-scripts script').forEach(oldScript => {
            const script = document.createElement('script');
            script.textContent = oldScript.textContent;
            oldScript.replaceWith(script);
        });
    }

    /** Scrollbar menu dan filter disembunyikan, jadi pastikan pilihan aktif selalu terlihat. */
    function revealActiveItems() {
        document.querySelectorAll('.sidebar-nav, .category-tabs').forEach(list => {
            const active = list.querySelector('.active');
            if (!active) return;
            const item = active.getBoundingClientRect();
            const box = list.getBoundingClientRect();
            if (item.bottom > box.bottom - 24) list.scrollTop += item.bottom - box.bottom + 32;
            if (item.top < box.top) list.scrollTop += item.top - box.top;
            if (item.right > box.right) list.scrollLeft += item.right - box.right + 16;
        });
    }

    function markActive(url) {
        const path = new URL(url).pathname;
        const links = [...document.querySelectorAll('.sidebar-link, .nav-link')];
        if (!links.some(link => link.pathname === path)) return;
        links.forEach(link => {
            const isActive = link.pathname === path;
            link.classList.toggle('active', isActive);
            if (!isActive) link.removeAttribute('aria-current');
        });
    }

    function setLoading(isLoading) {
        document.documentElement.classList.toggle('is-page-loading', isLoading);
        const main = document.getElementById('main');
        main.toggleAttribute('inert', isLoading);
        main.setAttribute('aria-busy', String(isLoading));
    }

    function focusHeading() {
        const heading = document.querySelector('#main h1') || document.getElementById('main');
        heading.tabIndex = -1;
        heading.focus({ preventScroll: true });
    }

    async function visit(url, scrollTop = 0, onError = null) {
        const id = ++visitId;
        const scroll = () => window.scrollTo({ top: scrollTop, behavior: 'instant' });

        if (!onError) {
            currentUrl = url;
            hasUnsavedInput = false;
            markActive(url);
        }

        try {
            // Tampilkan salinan terakhir seketika; terkunci sampai data terbaru tiba.
            const snapshot = onError ? null : snapshots.get(url);
            const hasPreview = Boolean(snapshot && await swapPage(snapshot, { animate: true, onSwap: scroll }));
            if (id !== visitId) return;
            setLoading(true);

            const fresh = await takeFreshPage(url);
            if (id !== visitId) return;

            // Hanya pergantian pertama yang dianimasikan; pembaruan data setelah pratinjau langsung ditukar.
            if (!hasPreview || fresh.html !== snapshot) {
                const page = await swapPage(fresh.html, { animate: !hasPreview, onSwap: hasPreview ? null : scroll });
                if (!page) throw new Error('Halaman perlu dimuat penuh');
                remember(fresh.url, fresh.html, page);
                if (id !== visitId) return;
            }
            if (onError) {
                history[fresh.url === currentUrl ? 'replaceState' : 'pushState'](null, '', fresh.url);
                currentUrl = fresh.url;
                hasUnsavedInput = false;
                markActive(fresh.url);
            } else if (fresh.url !== url) {
                currentUrl = fresh.url;
                history.replaceState(null, '', fresh.url);
            }
            setLoading(false);
            runPageScripts();
            focusHeading();
            document.dispatchEvent(new CustomEvent('page:visit'));
            preloadStaticPages();
        } catch (error) {
            if (id !== visitId) return;
            if (onError) {
                setLoading(false);
                onError();
            } else {
                location.replace(url);
            }
        }
    }

    function navigate(url, keepScroll = false, onError = null) {
        scrollPositions.set(currentUrl, window.scrollY);
        if (!onError) history[url === currentUrl ? 'replaceState' : 'pushState'](null, '', url);
        document.getElementById('kasir-sidebar-scrim')?.click();
        try {
            document.querySelectorAll('[popover]:popover-open').forEach(el => el.hidePopover?.());
        } catch (_) {}
        visit(url, keepScroll ? window.scrollY : 0, onError);
    }

    document.addEventListener('page:query-updated', event => {
        const url = pageKey(event.detail);
        if (url === currentUrl) return;

        scrollPositions.set(currentUrl, window.scrollY);
        history.pushState(null, '', url);
        currentUrl = url;
    });

    document.addEventListener('click', event => {
        const link = instantLink(event.target);
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        // Form yang sudah diisi: pindah biasa agar isiannya masih ada saat menekan Back.
        if (hasUnsavedInput) return;

        event.preventDefault();
        navigate(pageKey(link.href), link.hasAttribute('data-keep-scroll'));
    });

    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const form = event.target;
        const url = new URL(form.getAttribute('action') || location.href, location.href);

        if (form.method === 'get' && !form.target && isSameLayout(url)) {
            event.preventDefault();
            url.search = new URLSearchParams(new FormData(form, event.submitter)).toString();
            const notice = document.getElementById(form.dataset.navigationError);
            if (!notice) {
                navigate(pageKey(url.href));
                return;
            }

            const message = notice.querySelector('[role="alert"]');
            const retry = notice.querySelector('button');
            notice.hidden = true;
            message.textContent = '';
            navigate(pageKey(url.href), false, () => {
                notice.hidden = false;
                message.textContent = navigator.onLine ? notice.dataset.errorMessage : notice.dataset.offlineMessage;
                retry.onclick = () => form.requestSubmit(event.submitter);
                retry.focus();
            });
            return;
        }

        // Jangan mengambil halaman lain saat form dikirim agar pesan sukses/gagal tidak terpakai lebih dulu.
        isLeaving = true;
        clearTimeout(hoverTimer);
    });

    document.addEventListener('input', event => {
        if (event.target.closest('#main form[method="POST" i]')) hasUnsavedInput = true;
    });

    window.addEventListener('popstate', () => {
        const url = pageKey(location.href);
        if (url !== currentUrl) visit(url, scrollPositions.get(url) ?? 0);
    });

    document.addEventListener('pointerover', event => {
        const link = instantLink(event.target);
        clearTimeout(hoverTimer);
        if (link && event.pointerType === 'mouse') hoverTimer = setTimeout(() => prefetch(link), HOVER_DELAY);
    });
    document.addEventListener('pointerdown', event => {
        const link = instantLink(event.target);
        if (link && event.button === 0) prefetch(link);
    });

    window.addEventListener('pageshow', () => {
        isLeaving = false;
        preloadStaticPages();
    });
})();
</script>
