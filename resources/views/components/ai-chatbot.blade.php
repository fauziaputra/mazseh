@php
    $waNumber = preg_replace('/[^0-9]/', '', (string) config('services.whatsapp.admin_number', '6285785180423'));
    $quickPrompts = [
        'Saya mau pergi ke Dieng selama 2 hari, budget saya 1,6 juta, kira-kira mobil yang cocok apa ya?' => 'Trip Dieng 2 hari (1,6 jt)',
        'Rekomendasi mobil untuk perjalanan keluarga' => 'Mobil untuk keluarga',
        'Rekomendasi wisata dan kuliner di tujuan saya' => 'Rekomendasi wisata & kuliner',
        'Apa saja syarat sewa lepas kunci?' => 'Syarat lepas kunci',
        'Hubungkan saya dengan admin via WhatsApp' => 'Bicara dengan staf',
    ];
@endphp

<button type="button" class="ai-fab" id="ai-chat-toggle" aria-label="Buka Maz Bot" aria-controls="ai-chat-window" aria-expanded="false" title="Tanya Maz Bot">
    <x-chat-mark />
    <span class="ai-zzz" aria-hidden="true"><i>z</i><i>z</i><i>z</i></span>
</button>

<div class="ai-say" id="ai-say" role="status" hidden>
    <button type="button" class="ai-say-text" id="ai-say-text"></button>
    <button type="button" class="ai-say-close" id="ai-say-close" aria-label="Tutup pesan Maz Bot" title="Tutup">
        <x-icon name="close" />
    </button>
</div>

<section class="ai-window" id="ai-chat-window" data-state="closed" role="dialog" aria-modal="false" aria-labelledby="ai-chat-title" inert>
    <header class="ai-header">
        <button type="button" class="ai-pet" aria-label="Elus Maz Bot" title="Elus aku">
            <x-chat-mark pettable />
        </button>
        <div class="ai-header-text">
            <strong id="ai-chat-title">Maz Bot</strong>
            <span><span aria-hidden="true"></span><span class="online-text"> Online</span> &middot; siap 24 jam</span>
        </div>
        <div class="ai-header-actions">
            <button type="button" class="ai-icon-btn" id="ai-chat-clear" aria-label="Mulai percakapan baru" title="Mulai percakapan baru">
                <x-icon name="edit" />
            </button>
            <button type="button" class="ai-icon-btn" id="ai-chat-close" aria-label="Tutup jendela chat" title="Tutup">
                <x-icon name="down" />
            </button>
        </div>
    </header>

    <div class="ai-body" id="ai-chat-body" aria-live="polite">
        <div class="ai-welcome">
            <button type="button" class="ai-pet" aria-label="Elus Maz Bot" title="Elus aku">
                <x-chat-mark pettable />
            </button>
            <h2>Halo, saya Maz Bot! Mau ke mana hari ini?</h2>
            <p>Ceritakan rencana wisata, durasi, atau budget Anda. Saya bantu pilihkan mobil, estimasi biaya, hingga rekomendasi rute, wisata, dan kuliner.</p>
        </div>

        <div class="ai-quick-prompts" id="ai-quick-prompts">
            @foreach($quickPrompts as $prompt => $label)
                <button type="button" class="ai-prompt-btn" data-prompt="{{ $prompt }}">{{ $label }}</button>
            @endforeach
        </div>
    </div>

    <div class="ai-footer">
        <a class="ai-handoff" href="https://wa.me/{{ $waNumber }}?text=Halo%20Admin%20MAZSEH,%20saya%20ingin%20konsultasi%20sewa%20mobil." target="_blank" rel="noopener">
            <x-icon name="phone" />
            <span>Butuh staf? <strong>Chat WhatsApp</strong></span>
        </a>
        <form class="ai-composer" id="ai-chat-form">
            @csrf
            <label for="ai-chat-input" class="sr-only">Tulis pertanyaan</label>
            <input type="text" class="ai-input" id="ai-chat-input" placeholder="Tulis pertanyaan…" autocomplete="off" maxlength="1000" required>
            <button type="submit" class="ai-send-btn" id="ai-chat-send" aria-label="Kirim pesan" disabled>
                <x-icon name="arrow" />
            </button>
        </form>
        <p class="ai-disclaimer">Jawaban AI (termasuk rekomendasi wisata &amp; kuliner) bisa keliru. Silakan periksa kembali sebelum berangkat.</p>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const STORAGE_HISTORY_KEY = 'mazseh_ai_chat_history_v1';
    const STORAGE_OPEN_KEY = 'mazseh_ai_chat_open_v1';
    const CHEVRON_PATH = 'm9 5 7 7-7 7';
    const PHONE_PATH = 'm5 3 4 5-2 3a15 15 0 0 0 6 6l3-2 5 4c-5 7-23-11-16-16Z';

    const toggle = document.getElementById('ai-chat-toggle');
    const closeBtn = document.getElementById('ai-chat-close');
    const clearBtn = document.getElementById('ai-chat-clear');
    const windowEl = document.getElementById('ai-chat-window');
    const form = document.getElementById('ai-chat-form');
    const input = document.getElementById('ai-chat-input');
    const sendBtn = document.getElementById('ai-chat-send');
    const body = document.getElementById('ai-chat-body');

    if (!toggle || !windowEl || !form || !input || !body) return;

    const initialMarkup = body.innerHTML;
    let chatMessages = loadHistory();
    let isSending = false;

    function formatTime(date = new Date()) {
        return String(date.getHours()).padStart(2, '0') + ':' + String(date.getMinutes()).padStart(2, '0');
    }

    function loadHistory() {
        try {
            const raw = sessionStorage.getItem(STORAGE_HISTORY_KEY);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function saveHistory() {
        try {
            sessionStorage.setItem(STORAGE_HISTORY_KEY, JSON.stringify(chatMessages.slice(-20)));
        } catch (e) {
            // Abaikan jika sessionStorage penuh atau diblokir
        }
    }

    function rememberOpenState(isOpen) {
        try { sessionStorage.setItem(STORAGE_OPEN_KEY, isOpen ? '1' : '0'); } catch (e) {}
    }

    function scrollToLatest(smooth = true) {
        body.scrollTo({ top: body.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
    }

    function setOpen(isOpen, { animate = true, restoreFocus = true } = {}) {
        if (!animate) {
            windowEl.classList.add('is-instant');
            toggle.classList.add('is-instant');
        }

        windowEl.dataset.state = isOpen ? 'open' : 'closed';
        windowEl.toggleAttribute('inert', !isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
        toggle.setAttribute('aria-label', isOpen ? 'Tutup Maz Bot' : 'Buka Maz Bot');
        toggle.title = isOpen ? 'Tutup chat' : 'Tanya Maz Bot';
        rememberOpenState(isOpen);

        if (isOpen) {
            scrollToLatest(false);
            input.focus({ preventScroll: true });
        } else if (restoreFocus) {
            toggle.focus({ preventScroll: true });
        }

        if (!animate) {
            requestAnimationFrame(() => requestAnimationFrame(() => {
                windowEl.classList.remove('is-instant');
                toggle.classList.remove('is-instant');
            }));
        }
    }

    /** Maz Bot hidup: mengantuk saat sepi, bereaksi atas kejadian, dan menyapa lewat gelembung teks. */
    function bringToLife() {
        const say = document.getElementById('ai-say');
        const sayText = document.getElementById('ai-say-text');
        const MOODS = ['cheer', 'wave', 'worried', 'sad'];
        const TIP_AFTER = 15000;
        const DROWSY_AFTER = 40000;
        const ASLEEP_AFTER = 20000;
        // Jeda minimal antar gelembung dan jeda sebelum pesan yang sama boleh muncul lagi.
        const MIN_GAP = 25000;
        const REPEAT_AFTER = { home: 240000, tip: 120000, wake: 120000, 'hover-car': 180000, bottom: 300000, search: 15000 };
        const DEFAULT_REPEAT = 180000;
        const TIPS = [
            'Tahu nggak? Pakai sopir bisa bikin perjalanan jauh lebih santai.',
            'Butuh mobil buat rombongan? Aku bisa carikan yang 7 kursi.',
            'Unggah KTP & SIM sekali, pesanan berikutnya jadi lebih cepat.',
            'Mau tanya tarif atau syarat sewa? Klik aku saja.',
            'Pesan lebih awal biar mobil favoritmu masih tersedia.',
        ];
        const WAKE_LINES = ['Eh, aku cuma merem sebentar kok!', 'Hoahm... aku sudah bangun!', 'Aku nggak tidur, cuma mengistirahatkan mata.'];
        let sayTimer = 0;
        let moodTimer = 0;
        let idleTimer = 0;
        let tipTimer = 0;
        let sleepTimer = 0;
        let lastActivity = 0;
        let lastBubbleAt = 0;
        let lastLine = '';
        let idleState = 'awake';

        function isChatOpen() {
            return windowEl.dataset.state === 'open';
        }

        function isTyping() {
            return document.activeElement?.matches?.('#main input:not([type=checkbox]):not([type=radio]), #main textarea, #main select') ?? false;
        }

        function pick(lines) {
            const options = lines.filter(line => line && line !== lastLine);
            return options.length ? options[Math.floor(Math.random() * options.length)] : lines[0];
        }

        /** Boleh bicara? Pesan kejadian (force) selalu boleh; sisanya menunggu jeda. */
        function mayShow(key, force = false) {
            if (isChatOpen()) return false;
            if (force) return true;
            if (isTyping() || !say.hidden || Date.now() - lastBubbleAt < MIN_GAP) return false;
            try {
                const seenAt = Number(sessionStorage.getItem('mazbot_seen_' + key) || 0);
                return Date.now() - seenAt > (REPEAT_AFTER[key] ?? DEFAULT_REPEAT);
            } catch (e) {
                return true;
            }
        }

        function remember(key) {
            lastBubbleAt = Date.now();
            try { sessionStorage.setItem('mazbot_seen_' + key, String(Date.now())); } catch (e) {}
        }

        function hideBubble() {
            clearTimeout(sayTimer);
            say.classList.remove('is-visible');
            setTimeout(() => { if (!say.classList.contains('is-visible')) say.hidden = true; }, 250);
        }

        function showBubble(text, duration = 7000) {
            if (isChatOpen() || !text) return;
            lastLine = text;
            sayText.textContent = text;
            say.hidden = false;
            requestAnimationFrame(() => say.classList.add('is-visible'));
            clearTimeout(sayTimer);
            sayTimer = setTimeout(hideBubble, duration);
        }

        /** Satu pintu untuk semua gelembung: cek jeda, catat, beri ekspresi, lalu tampilkan. */
        function speak(key, lines, mood = 'wave', { force = false, delay = 0 } = {}) {
            if (!mayShow(key, force)) return false;
            remember(key);
            setTimeout(() => {
                if (isChatOpen()) return;
                react(mood);
                showBubble(pick([].concat(lines)));
            }, delay);
            return true;
        }

        function react(mood) {
            if (!MOODS.includes(mood)) return;
            toggle.classList.remove(...MOODS.map(name => 'mood-' + name));
            void toggle.offsetWidth;
            toggle.classList.add('mood-' + mood);
            clearTimeout(moodTimer);
            moodTimer = setTimeout(() => toggle.classList.remove('mood-' + mood), 2400);
        }

        function setIdle(state) {
            idleState = state;
            toggle.classList.toggle('is-drowsy', state === 'drowsy');
            toggle.classList.toggle('is-asleep', state === 'asleep');
        }

        function wake() {
            const wasAsleep = idleState === 'asleep';
            setIdle('awake');
            [idleTimer, tipTimer, sleepTimer].forEach(clearTimeout);
            const tryTip = () => {
                if (idleState === 'awake' && !speak('tip', TIPS)) tipTimer = setTimeout(tryTip, 8000);
            };
            tipTimer = setTimeout(tryTip, TIP_AFTER);
            idleTimer = setTimeout(() => {
                if (isChatOpen() || !say.hidden) return wake();
                setIdle('drowsy');
                sleepTimer = setTimeout(() => setIdle('asleep'), ASLEEP_AFTER);
            }, DROWSY_AFTER);

            if (wasAsleep) {
                replayAnimation(toggle, 'is-tapped');
                speak('wake', WAKE_LINES, 'wave', { delay: 450 });
            }
        }

        function onActivity() {
            const now = Date.now();
            if (idleState === 'awake' && now - lastActivity < 1000) return;
            lastActivity = now;
            wake();
        }

        function readCue() {
            const cue = document.querySelector('#main [data-bot-cue]');
            if (cue) {
                const key = cue.dataset.key;
                wake();
                const lines = cue.dataset.text.split('|');
                const pageUrl = location.href;
                const trySpeak = (attempt = 0) => {
                    if (location.href !== pageUrl) return;
                    if (!speak(key || 'event', lines, cue.dataset.mood, { force: !key, delay: attempt ? 0 : 700 }) && attempt < 3) {
                        setTimeout(() => trySpeak(attempt + 1), 10000);
                    }
                };
                trySpeak();
            }

            // Hasil pencarian katalog: sebutkan berapa mobil yang cocok.
            if (location.pathname === '/cars' && location.search) {
                const count = document.querySelectorAll('#main .car-card').length;
                speak('search', count
                    ? [`Ketemu ${count} mobil yang cocok. Mau aku bantu pilih?`, `Ada ${count} pilihan buatmu. Bingung? Tanya aku.`]
                    : ['Belum ada yang cocok. Coba geser tanggalnya, atau tanya aku.'],
                    count ? 'cheer' : 'worried', { delay: 600 });
            }
        }

        // Kursor lama di satu kartu mobil: tawarkan bantuan soal mobil itu.
        let hoverTimer = 0;
        document.addEventListener('pointerover', event => {
            const card = event.target.closest?.('.car-card');
            if (!card || card.contains(event.relatedTarget)) return;
            clearTimeout(hoverTimer);
            hoverTimer = setTimeout(() => {
                const name = card.querySelector('h3')?.textContent.trim();
                if (name) speak('hover-car', [`Penasaran sama ${name}? Tanya aku soal tarif atau kapasitasnya.`, `${name} pilihan bagus! Mau aku cek detailnya?`]);
            }, 2500);
        });
        document.addEventListener('pointerout', event => {
            const card = event.target.closest?.('.car-card');
            if (card && !card.contains(event.relatedTarget)) clearTimeout(hoverTimer);
        });

        // Sampai di bagian bawah halaman yang panjang.
        window.addEventListener('scroll', () => {
            const atBottom = innerHeight + scrollY >= document.documentElement.scrollHeight - 120;
            if (atBottom && document.documentElement.scrollHeight > innerHeight * 1.8) {
                speak('bottom', ['Sudah sampai bawah. Belum ketemu yang pas? Tanya aku saja.', 'Masih bingung? Ceritakan rencanamu, aku bantu.']);
            }
        }, { passive: true });

        sayText.addEventListener('click', () => {
            hideBubble();
            setOpen(true);
        });
        document.getElementById('ai-say-close').addEventListener('click', hideBubble);
        say.addEventListener('mouseenter', () => clearTimeout(sayTimer));
        say.addEventListener('mouseleave', () => { sayTimer = setTimeout(hideBubble, 2500); });
        toggle.addEventListener('click', () => { hideBubble(); wake(); });

        ['pointermove', 'pointerdown', 'keydown', 'scroll', 'touchstart'].forEach(type => {
            window.addEventListener(type, onActivity, { passive: true });
        });
        document.addEventListener('page:visit', readCue);

        wake();
        readCue();
    }

    function replayAnimation(element, className) {
        element.classList.remove(className);
        void element.offsetWidth;
        element.classList.add(className);
    }

    /** Mata robot melirik ke arah cursor, hanya untuk perangkat dengan mouse. */
    function followCursor() {
        const canFollow = window.matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
        let pointer = null;
        let frame = 0;

        function look() {
            frame = 0;
            document.querySelectorAll('.chat-mark').forEach(mark => {
                let x = 0;
                let y = 0;
                if (pointer && canFollow.matches) {
                    const box = mark.getBoundingClientRect();
                    const dx = pointer.x - (box.left + box.width / 2);
                    const dy = pointer.y - (box.top + box.height / 2);
                    const reach = Math.max(Math.hypot(dx, dy), 120);
                    x = dx / reach;
                    y = dy / reach;
                }
                mark.style.setProperty('--look-x', x.toFixed(3));
                mark.style.setProperty('--look-y', y.toFixed(3));
            });
        }

        function queueLook(nextPointer) {
            pointer = nextPointer;
            frame = frame || requestAnimationFrame(look);
        }

        document.addEventListener('pointermove', (event) => {
            if (event.pointerType === 'mouse') queueLook({ x: event.clientX, y: event.clientY });
        }, { passive: true });
        document.documentElement.addEventListener('pointerleave', () => queueLook(null));
    }

    function bindQuickPrompts() {
        body.querySelectorAll('.ai-prompt-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const promptText = btn.getAttribute('data-prompt');
                if (promptText && !isSending) {
                    input.value = promptText;
                    syncSendState();
                    form.requestSubmit();
                }
            });
        });
    }

    function removeIntro() {
        body.querySelectorAll('#ai-quick-prompts, .ai-welcome').forEach(el => el.remove());
    }

    function clearSuggestedReplies() {
        body.querySelectorAll('.ai-suggested-row').forEach(el => el.remove());
    }

    function renderStoredHistory() {
        if (chatMessages.length === 0) return;
        removeIntro();

        chatMessages.forEach((item, index) => {
            const domRole = item.role === 'model' ? 'bot' : 'user';
            appendBubble(item.text, domRole, item.time, false);
            if (domRole === 'bot' && Array.isArray(item.recommended_cars) && item.recommended_cars.length > 0) {
                appendCarActions(item.recommended_cars, false);
            }
            if (domRole === 'bot' && item.whatsapp_url) {
                appendWhatsappAction(item.whatsapp_url, false);
            }
            if (
                index === chatMessages.length - 1
                && domRole === 'bot'
                && Array.isArray(item.suggested_replies)
                && item.suggested_replies.length > 0
            ) {
                appendSuggestedReplies(item.suggested_replies, false);
            }
        });
    }

    function syncSendState() {
        sendBtn.disabled = isSending || input.value.trim() === '';
    }

    bindQuickPrompts();
    renderStoredHistory();

    // Pulihkan status buka/tutup jendela saat berpindah halaman tanpa animasi masuk
    try {
        if (sessionStorage.getItem(STORAGE_OPEN_KEY) === '1') {
            setOpen(true, { animate: false });
        }
    } catch (e) {}

    toggle.addEventListener('click', () => {
        replayAnimation(toggle, 'is-tapped');
        setOpen(windowEl.dataset.state !== 'open');
    });
    toggle.addEventListener('animationend', (event) => {
        if (event.animationName === 'mark-hop') toggle.classList.remove('is-tapped');
    });
    followCursor();
    bringToLife();

    windowEl.addEventListener('click', (event) => {
        const pet = event.target.closest('.ai-pet');
        if (pet) replayAnimation(pet, 'is-petted');
    });
    windowEl.addEventListener('mousedown', (event) => {
        // Fokus tetap di kolom pesan saat robot dielus
        if (event.target.closest('.ai-pet')) event.preventDefault();
    });
    windowEl.addEventListener('animationend', (event) => {
        if (event.animationName === 'mark-pet') event.target.closest('.ai-pet').classList.remove('is-petted');
    });

    closeBtn.addEventListener('click', () => setOpen(false));
    windowEl.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') setOpen(false);
    });
    input.addEventListener('input', syncSendState);

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            chatMessages = [];
            try { sessionStorage.removeItem(STORAGE_HISTORY_KEY); } catch (e) {}
            body.innerHTML = initialMarkup;
            bindQuickPrompts();
            input.focus();
        });
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const text = input.value.trim();
        if (!text || isSending) return;

        removeIntro();
        clearSuggestedReplies();

        const historyPayload = chatMessages.slice(-10).map(item => ({
            role: item.role,
            text: item.text
        }));

        const userTime = formatTime();
        appendBubble(text, 'user', userTime);
        chatMessages.push({ role: 'user', text: text, time: userTime });
        saveHistory();

        input.value = '';
        isSending = true;
        syncSendState();

        const typingEl = appendTypingIndicator();

        try {
            const resp = await fetch('{{ route("ai-chat.send") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ message: text, history: historyPayload })
            });

            typingEl.remove();

            if (resp.status === 429) {
                appendBubble('Anda mengirim pesan terlalu cepat. Mohon tunggu sebentar sebelum bertanya kembali.', 'bot');
                return;
            }

            const data = await resp.json();

            if (resp.ok && data && data.reply) {
                const botTime = formatTime();
                const recommendedCars = Array.isArray(data.recommended_cars) ? data.recommended_cars : [];
                const waUrl = (data.status === 'dialihkan_ke_wa' && data.whatsapp_url) ? data.whatsapp_url : null;
                const suggestedReplies = Array.isArray(data.suggested_replies) ? data.suggested_replies : [];

                appendBubble(data.reply, 'bot', botTime);
                if (recommendedCars.length > 0) {
                    appendCarActions(recommendedCars);
                }
                if (waUrl) {
                    appendWhatsappAction(waUrl);
                }
                if (suggestedReplies.length > 0) {
                    appendSuggestedReplies(suggestedReplies);
                }

                chatMessages.push({
                    role: 'model',
                    text: data.reply,
                    time: botTime,
                    recommended_cars: recommendedCars,
                    whatsapp_url: waUrl,
                    suggested_replies: suggestedReplies
                });
                saveHistory();
            } else {
                appendBubble('Maaf, sistem sedang sibuk. Silakan hubungi tim kami via WhatsApp.', 'bot');
            }
        } catch (err) {
            typingEl.remove();
            appendBubble('Koneksi terputus. Silakan coba kembali atau hubungi WhatsApp kami.', 'bot');
        } finally {
            isSending = false;
            syncSendState();
            input.focus();
        }
    });

    function createIcon(path) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'od-icon');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        const pathEl = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        pathEl.setAttribute('d', path);
        svg.appendChild(pathEl);
        return svg;
    }

    function appendRow(role, node, animate = true) {
        const row = document.createElement('div');
        row.className = 'ai-row ' + role + (animate ? ' is-new' : '');
        row.appendChild(node);
        body.appendChild(row);
        scrollToLatest(animate);
        return row;
    }

    function appendBubble(text, role, timeStr = formatTime(), animate = true) {
        const bubble = document.createElement('div');
        bubble.className = 'ai-bubble ' + role;
        bubble.innerHTML = escapeHtml(text).replace(/\n/g, '<br>');

        const time = document.createElement('span');
        time.className = 'ai-bubble-time';
        time.textContent = timeStr;
        bubble.appendChild(time);

        return appendRow(role, bubble, animate);
    }

    function appendTypingIndicator() {
        const bubble = document.createElement('div');
        bubble.className = 'ai-bubble bot ai-typing';
        bubble.setAttribute('aria-label', 'Maz Bot sedang mengetik');
        bubble.innerHTML = '<span></span><span></span><span></span>';
        return appendRow('bot', bubble);
    }

    function appendCarActions(cars, animate = true) {
        const wrapper = document.createElement('div');
        wrapper.className = 'ai-car-actions';

        cars.forEach(car => {
            const url = String(car.url || '');
            if (!url.startsWith('/') && !url.startsWith(window.location.origin + '/')) {
                return;
            }

            const link = document.createElement('a');
            link.href = url;
            link.className = 'ai-car-card-link';

            const infoDiv = document.createElement('div');
            const titleEl = document.createElement('strong');
            titleEl.textContent = String(car.name || 'Unit Mobil');

            const metaEl = document.createElement('span');
            metaEl.className = 'ai-car-card-meta';
            const isAvailable = car.status === 'tersedia';
            const statusEl = document.createElement('span');
            statusEl.className = 'ai-car-status ' + (isAvailable ? 'is-available' : 'is-maintenance');
            statusEl.textContent = isAvailable ? 'Tersedia' : 'Perawatan';
            metaEl.append(`${String(car.price || '')}/hari · `, statusEl);

            infoDiv.append(titleEl, metaEl);
            link.append(infoDiv, createIcon(CHEVRON_PATH));
            wrapper.appendChild(link);
        });

        if (wrapper.children.length > 0) {
            appendRow('bot', wrapper, animate);
        }
    }

    function appendWhatsappAction(url, animate = true) {
        if (typeof url !== 'string' || !url.startsWith('https://wa.me/')) {
            return;
        }

        const link = document.createElement('a');
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener';
        link.className = 'ai-wa-btn';
        link.append(createIcon(PHONE_PATH), 'Lanjutkan di WhatsApp');

        appendRow('bot', link, animate);
    }

    function appendSuggestedReplies(replies, animate = true) {
        clearSuggestedReplies();
        if (!Array.isArray(replies) || replies.length === 0) return;

        const wrapper = document.createElement('div');
        wrapper.className = 'ai-suggested-replies';
        wrapper.setAttribute('role', 'group');
        wrapper.setAttribute('aria-label', 'Saran pertanyaan lanjutan');

        replies.slice(0, 3).forEach(label => {
            const text = String(label || '').trim();
            if (!text) return;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ai-reply-chip';
            btn.textContent = text;
            btn.addEventListener('click', () => {
                if (isSending) return;
                clearSuggestedReplies();
                input.value = text;
                syncSendState();
                form.requestSubmit();
            });
            wrapper.appendChild(btn);
        });

        if (wrapper.children.length > 0) {
            const row = appendRow('bot', wrapper, animate);
            row.classList.add('ai-suggested-row');
        }
    }

    function escapeHtml(str) {
        const p = document.createElement('p');
        p.textContent = str;
        return p.innerHTML;
    }
});
</script>
