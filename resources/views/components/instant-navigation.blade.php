{{--
    Perpindahan menu sidebar staf tanpa memuat ulang browser.
    Elemen ber-atribut data-panel-swap ditukar dengan versi dari halaman tujuan.
    Halaman yang membawa script atau style sendiri tetap dibuka dengan pemuatan biasa.
--}}
<script>
(function () {
    const PREFETCH_MAX_AGE = 5000;
    const HOVER_DELAY = 60;

    const snapshots = new Map();
    const prefetches = new Map();
    const scrollPositions = new Map();
    let currentUrl = pageKey(location.href);
    let visitId = 0;
    let hoverTimer = 0;
    let isLeaving = false;

    // Halaman dengan pesan sukses/gagal tidak disimpan supaya pesannya tidak muncul lagi.
    if (!document.querySelector('#main > .notice')) {
        snapshots.set(currentUrl, document.documentElement.outerHTML);
    }

    // Scrollbar sidebar disembunyikan, jadi pastikan menu aktif selalu terlihat saat halaman dibuka.
    const nav = document.querySelector('.sidebar-nav');
    const activeLink = nav.querySelector('.active');
    if (activeLink) {
        nav.scrollTop = Math.max(0, activeLink.getBoundingClientRect().bottom - nav.getBoundingClientRect().bottom + 32);
    }

    function pageKey(href) {
        const url = new URL(href, location.href);
        return url.origin + url.pathname + url.search;
    }

    function sidebarLink(target) {
        const link = target instanceof Element ? target.closest('#kasir-sidebar a[href]') : null;
        return link && link.origin === location.origin ? link : null;
    }

    function isSidebarPage(href) {
        const path = new URL(href).pathname;
        return [...document.querySelectorAll('#kasir-sidebar a[href]')].some(link => link.pathname === path);
    }

    function stylesheets(page) {
        return [...page.querySelectorAll('link[rel=stylesheet]')].map(link => link.getAttribute('href')).join();
    }

    function canSwap(page) {
        return page.querySelector('#kasir-sidebar')
            && !page.querySelector('#page-scripts script, #main script, style')
            && stylesheets(page) === stylesheets(document);
    }

    async function requestPage(url, headers = {}) {
        const response = await fetch(url, { headers: { Accept: 'text/html', ...headers }, credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok || pageKey(response.url) !== url) throw new Error('Halaman perlu dimuat penuh');
        return response.text();
    }

    function prefetch(url) {
        const cached = prefetches.get(url);
        if (isLeaving || url === currentUrl || (cached && Date.now() - cached.startedAt < PREFETCH_MAX_AGE)) return;
        const html = requestPage(url, { Purpose: 'prefetch' });
        html.catch(() => prefetches.delete(url));
        prefetches.set(url, { html, startedAt: Date.now() });
    }

    function takeFreshPage(url) {
        const cached = prefetches.get(url);
        prefetches.delete(url);
        return cached && Date.now() - cached.startedAt < PREFETCH_MAX_AGE ? cached.html : requestPage(url);
    }

    function swapPage(html) {
        const page = new DOMParser().parseFromString(html, 'text/html');
        if (!canSwap(page)) return false;

        const navScroll = document.querySelector('.sidebar-nav').scrollTop;
        document.querySelectorAll('[data-panel-swap]').forEach(current => {
            const next = page.querySelector(`[data-panel-swap="${current.dataset.panelSwap}"]`);
            if (next) current.replaceWith(document.adoptNode(next));
        });
        document.querySelector('.sidebar-nav').scrollTop = navScroll;
        document.title = page.title;
        return true;
    }

    function markActive(url) {
        document.querySelectorAll('.sidebar-link').forEach(link => {
            const isActive = pageKey(link.href) === url;
            link.classList.toggle('active', isActive);
            link.toggleAttribute('aria-current', isActive);
            if (isActive) link.setAttribute('aria-current', 'page');
        });
    }

    function setLoading(isLoading) {
        document.documentElement.classList.toggle('is-panel-loading', isLoading);
        const main = document.getElementById('main');
        main.toggleAttribute('inert', isLoading);
        main.setAttribute('aria-busy', String(isLoading));
    }

    function focusHeading() {
        const heading = document.querySelector('#main h1') || document.getElementById('main');
        heading.tabIndex = -1;
        heading.focus({ preventScroll: true });
    }

    async function visit(url, scrollTop = 0) {
        const id = ++visitId;
        const scroll = () => window.scrollTo({ top: scrollTop, behavior: 'instant' });

        currentUrl = url;
        markActive(url);

        // Tampilkan salinan terakhir seketika; terkunci sampai data terbaru tiba.
        const snapshot = snapshots.get(url);
        if (snapshot && swapPage(snapshot)) scroll();
        setLoading(true);

        try {
            const html = await takeFreshPage(url);
            if (id !== visitId) return;
            if (html !== snapshot) {
                if (!swapPage(html)) throw new Error('Halaman perlu dimuat penuh');
                if (!snapshot) scroll();
            }
            snapshots.set(url, html);
            setLoading(false);
            focusHeading();
        } catch (error) {
            if (id === visitId) location.replace(url);
        }
    }

    document.addEventListener('click', event => {
        const link = sidebarLink(event.target);
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        const url = pageKey(link.href);
        scrollPositions.set(currentUrl, window.scrollY);
        history[url === currentUrl ? 'replaceState' : 'pushState'](null, '', url);
        document.getElementById('kasir-sidebar-scrim').click();
        visit(url);
    });

    window.addEventListener('popstate', () => {
        const url = pageKey(location.href);
        if (url === currentUrl) return;
        if (!isSidebarPage(url)) {
            location.reload();
            return;
        }
        visit(url, scrollPositions.get(url) ?? 0);
    });

    document.addEventListener('pointerover', event => {
        const link = sidebarLink(event.target);
        clearTimeout(hoverTimer);
        if (link && event.pointerType === 'mouse') hoverTimer = setTimeout(() => prefetch(pageKey(link.href)), HOVER_DELAY);
    });
    ['pointerdown', 'focusin'].forEach(type => document.addEventListener(type, event => {
        const link = sidebarLink(event.target);
        if (link) prefetch(pageKey(link.href));
    }));

    // Jangan mengambil halaman lain saat form dikirim agar pesan sukses/gagal tidak terpakai lebih dulu.
    document.addEventListener('submit', () => { isLeaving = true; clearTimeout(hoverTimer); });
    window.addEventListener('pageshow', () => { isLeaving = false; });
})();
</script>
