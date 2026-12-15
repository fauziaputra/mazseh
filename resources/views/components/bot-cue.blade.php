{{-- Isyarat untuk Maz Bot: reaksi atas kejadian (dari pesan sesi) atau sapaan sesuai halaman. --}}
@php
    $route = request()->route()?->getName();
    $success = (string) session('success');
    $hasError = session('error') || $errors->any();
    $firstName = auth()->check() ? Str::words(auth()->user()->name, 1, '') : null;
    $hour = now()->hour;
    $greeting = match (true) {
        $hour < 11 => 'Selamat pagi',
        $hour < 15 => 'Selamat siang',
        $hour < 18 => 'Selamat sore',
        default => 'Selamat malam',
    };

    /** @var array{0: string, 1: string, 2?: string}|null $cue  [mood, teks, kunci sekali-tampil] */
    $cue = null;

    if ($success !== '') {
        $cue = match (true) {
            $route === 'orders.payment' => ['cheer', 'Yeay, pesananmu sudah tercatat! Tinggal selesaikan pembayarannya ya.'],
            $route === 'orders.confirmed' => ['cheer', 'Konfirmasi pembayaran terkirim! Kasir MAZSEH segera memeriksanya.'],
            str_starts_with($success, 'Selamat datang kembali') => ['wave', "Halo lagi, {$firstName}! Senang kamu kembali."],
            str_starts_with($success, 'Akun berhasil dibuat') => ['cheer', 'Akunmu sudah jadi! Yuk, masuk dan mulai perjalanan.'],
            str_contains($success, 'berhasil keluar') => ['wave', 'Sampai jumpa lagi! Hati-hati di jalan.'],
            str_contains($success, 'berhasil dibatalkan') => ['sad', 'Pesanan dibatalkan. Kalau berubah pikiran, aku siap bantu cari mobil lagi.'],
            str_contains($success, 'Kata sandi') => ['cheer', 'Beres! Sekarang masuk dengan kata sandi barumu.'],
            str_contains($success, 'Pesan Anda telah kami terima') => ['cheer', 'Pesanmu sudah sampai ke tim kami!'],
            default => ['cheer', 'Beres, sudah tersimpan!'],
        };
    } elseif ($hasError) {
        $cue = ['worried', 'Waduh, ada yang belum pas. Cek pesan merahnya ya.'];
    } else {
        $cue = match ($route) {
            'home' => ['wave', "{$greeting}! Aku Maz Bot. Mau cari mobil untuk ke mana?|{$greeting}! Rencana jalan-jalan ke mana nih?|Halo lagi! Butuh rekomendasi mobil? Klik aku.", 'home'],
            'catalog.index' => ['wave', 'Bingung pilih mobil? Ceritakan rencanamu, aku bantu carikan.|Berapa orang yang ikut? Aku bisa saranin mobil yang pas.|Butuh yang irit atau yang lega? Tanya aku saja.', 'catalog'],
            'catalog.show' => ['wave', 'Mau tanya soal mobil ini? Klik aku saja.|Penasaran tarif pakai sopir? Tanya aku.|Cek dulu tanggalnya, lalu tinggal pesan.', 'car'],
            'checkout.create' => ['cheer', 'Sebentar lagi berangkat! Isi datanya pelan-pelan, aku temani.|Bingung pilih lepas kunci atau pakai sopir? Tanya aku.', 'checkout'],
            'orders.payment' => ['wave', 'Setelah membayar, jangan lupa kirim konfirmasinya ya.|Pilih metode yang paling mudah buatmu. Aku tunggu di sini.', 'payment'],
            'orders.index' => ['wave', 'Ini semua perjalananmu bersama MAZSEH.|Ada pesanan yang mau ditanyakan? Klik aku.', 'orders'],
            'orders.show' => ['wave', 'Mau ubah atau tanya soal pesanan ini? Aku bantu.|Status pesananmu selalu terbarui di sini.', 'order'],
            'about' => ['wave', 'Senang kamu mau kenal MAZSEH lebih dekat!', 'about'],
            'contact' => ['wave', 'Mau cepat? Tanya aku dulu, atau langsung ke WhatsApp staf.', 'contact'],
            'profile.edit' => ['wave', 'Jangan lupa unggah KTP & SIM, supaya pesanan berikutnya lebih cepat.', 'profile'],
            default => null,
        };
    }
@endphp

@if($cue)
    <div hidden data-bot-cue data-mood="{{ $cue[0] }}" data-text="{{ $cue[1] }}" @isset($cue[2]) data-key="{{ $cue[2] }}" @endisset></div>
@endif
