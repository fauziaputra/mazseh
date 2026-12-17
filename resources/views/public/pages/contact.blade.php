<x-layouts.app title="Hubungi Kami | MAZSEH">
    @php
        $waNumber = preg_replace('/[^0-9]/', '', (string) config('services.whatsapp.admin_number', '6285785180423')) ?: '6285785180423';
        $waDisplay = str_starts_with($waNumber, '62')
            ? '+62 '.preg_replace('/^(\d{3})(\d{4})(\d+)$/', '$1-$2-$3', substr($waNumber, 2))
            : '+'.$waNumber;
        $waUrl = 'https://wa.me/'.$waNumber.'?text='.rawurlencode('Halo Admin MAZSEH, saya ingin bertanya mengenai layanan sewa mobil.');
    @endphp

    <div class="container">
        <div class="page-top">
            <div class="breadcrumbs">
                <a href="{{ route('home') }}">Beranda</a>
                <x-icon name="chevron" />
                <span>Hubungi kami</span>
            </div>
            <div class="page-title">
                <h1>Mari bicarakan perjalanan Anda.</h1>
                <p>Sampaikan kebutuhan sewa, konsultasi rute, atau pertanyaan seputar pesanan Anda.</p>
            </div>
        </div>

        <div class="equal-col section-small">
            <div>
                <div class="contact-options">
                    <div class="contact-option">
                        <x-icon name="car" />
                        <div>
                            <h3>Bantuan Memilih Mobil</h3>
                            <p>Beritahu jumlah rombongan, tujuan perjalanan, dan durasi sewa Anda. Tim kami siap memberikan saran terbaik.</p>
                        </div>
                    </div>
                    <div class="contact-option">
                        <x-icon name="receipt" />
                        <div>
                            <h3>Pertanyaan Pesanan &amp; Tagihan</h3>
                            <p>Sertakan kode booking pesanan Anda untuk memudahkan penelusuran status transaksi dan jadwal serah-terima.</p>
                        </div>
                    </div>
                    <div class="contact-option">
                        <x-icon name="pin" />
                        <div>
                            <h3>Kantor Pusat &amp; Pool Utama</h3>
                            <p>Jl. Pemuda No. 88, Klaten, Jawa Tengah. Buka setiap hari pukul 07.00 - 22.00 WIB.</p>
                        </div>
                    </div>
                </div>

                <div class="spaced">
                    <div class="notice">
                        <x-icon name="phone" />
                        <span>
                            Layanan Darurat &amp; WhatsApp 24 Jam:
                            <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer" style="color:inherit; text-decoration:underline;"><strong>{{ $waDisplay }}</strong></a>
                        </span>
                    </div>
                </div>
            </div>

            <div class="panel">
                <h2 id="contact-form-heading" style="font-size:22px; margin-bottom:16px;">Kirim Pesan</h2>
                @if($errors->any())
                    <div class="notice error error-summary" role="alert">
                        <x-icon name="info" />
                        <span>Periksa kembali isian formulir Anda sebelum mengirim pesan.</span>
                    </div>
                @endif
                <form action="{{ route('contact.submit') }}" method="POST" aria-labelledby="contact-form-heading">
                    @csrf
                    <div class="field">
                        <label for="contact-name">Nama lengkap <span aria-hidden="true">*</span></label>
                        <input
                            id="contact-name"
                            name="name"
                            type="text"
                            autocomplete="name"
                            value="{{ old('name', Auth::user()->name ?? '') }}"
                            required
                            maxlength="80"
                            @error('name') class="has-error" aria-invalid="true" aria-describedby="contact-name-error" @enderror
                        >
                        @error('name')
                            <p id="contact-name-error" class="form-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="field">
                        <label for="contact-email">Alamat email <span aria-hidden="true">*</span></label>
                        <input
                            id="contact-email"
                            name="email"
                            type="email"
                            autocomplete="email"
                            autocorrect="off"
                            autocapitalize="none"
                            spellcheck="false"
                            value="{{ old('email', Auth::user()->email ?? '') }}"
                            required
                            maxlength="120"
                            @error('email') class="has-error" aria-invalid="true" aria-describedby="contact-email-error" @enderror
                        >
                        @error('email')
                            <p id="contact-email-error" class="form-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="field">
                        <label for="contact-topic">Topik <span aria-hidden="true">*</span></label>
                        <select
                            id="contact-topic"
                            name="topic"
                            required
                            @error('topic') class="has-error" aria-invalid="true" aria-describedby="contact-topic-error" @enderror
                        >
                            <option value="Pilihan mobil" @selected(old('topic') === 'Pilihan mobil')>Pilihan &amp; Rekomendasi Mobil</option>
                            <option value="Pesanan saya" @selected(old('topic') === 'Pesanan saya')>Pertanyaan Status Pesanan</option>
                            <option value="Kerja sama" @selected(old('topic') === 'Kerja sama')>Kerja Sama Perusahaan / Vendor</option>
                            <option value="Lainnya" @selected(old('topic') === 'Lainnya')>Lainnya</option>
                        </select>
                        @error('topic')
                            <p id="contact-topic-error" class="form-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="field">
                        <label for="contact-message">Pesan <span aria-hidden="true">*</span></label>
                        <textarea
                            id="contact-message"
                            name="message"
                            rows="4"
                            required
                            minlength="10"
                            maxlength="1000"
                            placeholder="Ceritakan detail rencana atau kendala Anda..."
                            aria-describedby="{{ $errors->has('message') ? 'contact-message-error ' : '' }}contact-message-hint"
                            @error('message') class="has-error" aria-invalid="true" @enderror
                        >{{ old('message') }}</textarea>
                        <span id="contact-message-hint" class="hint">Minimal 10 karakter, maksimal 1.000 karakter.</span>
                        @error('message')
                            <p id="contact-message-error" class="form-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="btn btn-primary wfull" style="margin-top:12px;">Kirim Pesan</button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
