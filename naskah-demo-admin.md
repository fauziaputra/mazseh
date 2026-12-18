# Naskah Demo Halaman Admin MAZSEH — Bagian Dzaky

Pelengkap `demo.md` untuk giliran admin (3:30–5:00) dan bahan menjawab juri. Semua nama menu, tombol, dan perilaku di bawah dicocokkan dengan kode terbaru di `main` (commit `6c760d4`).

**Peran Dzaky dalam cerita demo** — Fajar membuat pesanan, Fauzi memverifikasi pembayaran, lalu Dzaky menutup cerita dari sudut pemilik usaha: *apa dampak transaksi tadi ke bisnis, dan bisakah ditelusuri?*

---

## 1. Persiapan khusus jendela admin

- Login sebagai `admin@mazseh.demo` di profil browser sendiri. Secara bawaan 2FA (TOTP) wajib untuk staf. Kalau pakai mode demo, cek nilai `TWO_FACTOR_DEMO_MODE` di environment rekaman (`preview` atau `bypass`) dan uji login sebelum mulai.
- Sebelum giliran Dzaky, biarkan jendela di **Dashboard**. Setelah Fauzi menerima pembayaran, **muat ulang** halaman supaya angka terbaru masuk.
- Pastikan database demo punya pembayaran lunas di beberapa hari terakhir supaya grafik **Pendapatan** tidak kosong.
- Zoom browser 100–110% supaya tooltip grafik dan teks Audit Log terbaca di video.
- **Jangan klik** tombol **Jalankan Pembersihan Otomatis** (halaman Pengguna) saat rekaman. Tombol ini membatalkan pesanan kedaluwarsa, menghapus file KTP/SIM yang lewat masa retensi, dan mengirim email. Pesanan cadangan bisa ikut berubah.
- Siapkan kode booking dari Fajar di clipboard.

---

## 2. Naskah utama — 3:30–5:00

| Waktu | Di layar | Dialog |
| --- | --- | --- |
| 3:30–3:45 | Pindah ke jendela admin, muat ulang **Dashboard**. Sorot sekilas tiga kartu atas: **Laba Bersih**, **Armada Tersedia**, **Total Transaksi**. | “Ini Dashboard Eksekutif Admin. Begitu masuk, pemilik rental langsung melihat laba bersih, berapa unit yang siap disewa, dan jumlah transaksi.” |
| 3:45–4:05 | Pada panel **Pendapatan 14 hari**, klik **7 hari**. Arahkan kursor ke batang hari ini sampai tooltip muncul. | “Di grafik pendapatan, admin bisa mengganti rentang 7, 14, atau 30 hari. Total, rata-rata, dan puncaknya ikut menyesuaikan. Kalau kursor diarahkan ke batang hari ini, terlihat nominal dan jumlah pembayaran. Pembayaran yang baru diverifikasi Fauzi tadi sudah masuk ke sini.” |
| 4:05–4:15 | Scroll ke **Status Pesanan**, arahkan kursor ke lingkaran **Dikonfirmasi**. | “Di sebelahnya ada sebaran status pesanan. Pesanan kita tadi sekarang terhitung Dikonfirmasi.” |
| 4:15–4:40 | Klik **Audit Log** di sidebar → tempel kode booking di kolom **Cari keterangan atau IP address** → **Terapkan**. Tunjuk kolom **Waktu**, **Pengguna**, lalu **Keterangan** “Menerima pembayaran [kode] sebesar Rp… via …”. | “Untuk menelusuri satu transaksi, saya cari kode booking yang sama di Audit Log. Tercatat siapa yang menerima pembayaran, kapan, dari alamat IP mana, dan berapa nominalnya. Catatan ini dibuat otomatis oleh sistem, jadi setiap tindakan staf bisa dipertanggungjawabkan.” |
| 4:40–5:00 | Biarkan baris audit di layar. | “Tadi pelanggan menemukan unit sesuai jadwal dan mendapat kuitansi. Kasir memverifikasi pembayaran, dan admin melihat dampaknya ke pendapatan sekaligus menelusuri riwayatnya. MAZSEH membantu UMKM rental mengelola seluruh proses itu dalam satu aplikasi. Terima kasih.” |

> Catatan: kolom **Aksi** pada baris itu bertuliskan `UPDATE` dan kolom **Tabel** `pembayaran`. Kalimat “Menerima pembayaran …” ada di kolom **Keterangan**.

---

## 3. Sisipan tambahan untuk versi 6–7,5 menit

Pilih yang dibutuhkan agar total video tidak lewat batas. Urutan yang disarankan: setelah Audit Log, sebelum kalimat penutup.

| Sisipan | Durasi | Di layar | Dialog |
| --- | ---: | --- | --- |
| **Laporan keuangan** (ada di `demo.md`) | +45 detik | Klik **Laporan**. Tunjuk **Pendapatan Kotor**, **Total Refund**, **Biaya Pemeliharaan**, **Laba Bersih**. Arahkan kursor ke **Export CSV** dan **Cetak Laporan**. | “Dashboard untuk memantau harian, sedangkan Laporan untuk pembukuan. Pemilik memilih rentang tanggal, lalu sistem menghitung pendapatan kotor, dikurangi refund dan biaya servis, sehingga terlihat laba bersihnya. Laporan bisa diunduh sebagai CSV untuk Excel atau dicetak.” |
| **Armada & pemeliharaan** | +35 detik | Klik **Pemeliharaan**. Tunjuk form **Catat Pemeliharaan Baru** dan satu baris berstatus aktif. | “Saat mobil masuk bengkel, admin mencatatnya di sini. Statusnya otomatis berubah menjadi maintenance sehingga tidak bisa dipesan pelanggan. Setelah selesai, admin mengisi biaya akhir, mobil kembali tersedia, dan biayanya otomatis masuk ke laporan laba.” |
| **Pengguna & dokumen** | +30 detik | Klik **Pengguna**. Klik chip **Dokumen menunggu**. Tunjuk kolom **Dokumen KTP & SIM** dan pilihan **Peran**. | “Di sini admin mengelola pelanggan dan staf: mengatur peran, menonaktifkan akun, dan memeriksa dokumen KTP serta SIM. Dokumen identitas disimpan terenkripsi, setiap kali staf membukanya tercatat di Audit Log, dan file otomatis dihapus tujuh hari setelah sewa selesai.” |

---

## 4. Peta halaman admin — fungsi, fitur, cara kerja

Bahan hafalan untuk menjawab pertanyaan. Semua halaman ada di sidebar **ADMIN**. Admin juga bisa membuka **Panel Kasir** dan **Pengaturan** akun.

### Dashboard — “Dashboard Eksekutif Admin”
- **Fungsi:** ringkasan kondisi usaha dalam satu layar.
- **Fitur:**
  - Kartu **Laba Bersih** (rincian kotor, refund, biaya servis), **Armada Tersedia** (tersedia/total, disewakan, maintenance), **Total Transaksi** (aktif/selesai dan batal).
  - Pintasan antrean: **Pembayaran Pending**, **Dokumen Pending**, **Refund Pending**, **Servis Aktif** — masing-masing langsung membuka halaman yang sudah terfilter.
  - Grafik **Pendapatan** 7/14/30 hari (bawaan 14). Tooltip per hari berisi nominal dan jumlah pembayaran. Bisa dipakai dengan keyboard: panah kiri/kanan, Home, End.
  - **Status Pesanan**: lima lingkaran (Menunggu Pembayaran, Dikonfirmasi, Sedang Disewa, Selesai, Dibatalkan). Diklik → membuka daftar booking dengan status itu.
  - **Unit Terlaris** (5 unit paling sering disewa), **Transaksi Terbaru**, **Status Armada & Akses Cepat**, **Log Aktivitas Terbaru** (8 entri).
- **Cara kerja:** grafik menjumlahkan pembayaran berstatus lunas per hari berdasarkan waktu verifikasi kasir, jadi pembayaran yang baru diterima langsung masuk ke batang hari ini. Interaksi grafik dibuat tanpa library tambahan.

### Armada — “Katalog Armada Mobil”
- **Fungsi:** mengelola unit yang tampil di katalog pelanggan.
- **Fitur:** cari merk/model atau plat, filter status dan kategori, tambah/ubah/hapus unit (merk, plat, kategori, tahun, transmisi, kursi, bahan bakar, kota, tarif per hari, status, foto, fitur, slug URL).
- **Cara kerja:**
  - Unit tidak bisa dihapus selama masih punya pesanan aktif (menunggu pembayaran, dikonfirmasi, sedang disewa).
  - Setiap unit punya nomor versi. Kalau dua admin mengedit bersamaan, atau ada transaksi yang mengubah unit, penyimpanan kedua ditolak dengan pesan “Data mobil ini telah diubah oleh pengguna/transaksi lain”. Ini mencegah data saling menimpa.

### Kategori — “Kategori Mobil”
- **Fungsi:** pengelompokan armada (misalnya MPV, SUV) untuk filter katalog.
- **Cara kerja:** kategori yang masih dipakai unit tidak bisa dihapus.

### Pemeliharaan — “Pemeliharaan & Servis Armada”
- **Fungsi:** mencatat servis dan biaya perawatan.
- **Fitur:** form **Catat Pemeliharaan Baru** (unit, tanggal masuk, tanggal selesai opsional, jenis perawatan, biaya, keterangan bengkel), filter unit/status, tombol tandai selesai.
- **Cara kerja:**
  - Unit yang sedang disewa ditolak masuk bengkel: “Unit sedang disewa dan belum dapat dimasukkan ke bengkel.”
  - Servis tanpa tanggal selesai → status unit jadi **maintenance**, tidak bisa dipesan.
  - Ditandai selesai → unit kembali **tersedia**, biaya akhir masuk ke **Biaya Pemeliharaan** di laporan.

### Pengguna — “Manajemen Pengguna & Staf”
- **Fungsi:** mengelola akun pelanggan, kasir, dan admin.
- **Fitur:** chip filter (**Semua**, per peran, **Dokumen menunggu**, **Akun nonaktif**), cari nama/email/telepon, tambah dan ubah pengguna, ganti peran, setujui/tolak KTP & SIM, aktifkan/nonaktifkan akun, reset 2FA staf. Badge angka di sidebar menunjukkan dokumen yang menunggu verifikasi.
- **Cara kerja:**
  - Admin tidak bisa menurunkan peran, menonaktifkan, menghapus, atau mereset 2FA akunnya sendiri dari halaman ini, supaya tidak terkunci dari sistem.
  - Membuka file KTP/SIM tercatat sebagai `VIEW_DOCUMENT` di Audit Log.
  - **Jalankan Pembersihan Otomatis** menjalankan tugas rutin sekaligus: hapus file KTP/SIM yang lewat masa retensi 7 hari setelah sewa selesai, batalkan pesanan yang lewat batas bayar, kirim pengingat pembayaran, kirim peringatan H-7 dan nonaktifkan pelanggan yang tidak aktif 30 hari. Tugas yang sama juga tersedia sebagai perintah terjadwal.

### Laporan — “Laporan Keuangan & Operasional”
- **Fungsi:** pembukuan per periode.
- **Fitur:** filter **Tanggal Mulai**/**Tanggal Selesai**, kartu **Pendapatan Kotor**, **Total Refund**, **Biaya Pemeliharaan**, **Laba Bersih**, tabel **Rincian Transaksi** dan **Rincian Biaya Pemeliharaan Armada**, **Export CSV**, **Cetak Laporan**.
- **Cara kerja:** Laba Bersih = Pendapatan Kotor − Total Refund − Biaya Pemeliharaan. Export CSV dialirkan bertahap per 200 baris sehingga tetap ringan untuk data besar, dan isi sel dibersihkan agar aman dibuka di Excel.

### Audit Log — “Audit Log Aktivitas & Keamanan”
- **Fungsi:** jejak semua tindakan penting dan kejadian keamanan.
- **Fitur:** cari keterangan atau IP, filter **jenis aksi** dan **tabel**, kolom Waktu, Pengguna, Aksi, Tabel, IP Address, Keterangan.
- **Jenis aksi yang tercatat:**
  - `INSERT`, `UPDATE`, `DELETE` — perubahan data oleh staf.
  - `LOGIN_FAILED` — login atau kode 2FA salah.
  - `SQLI_ATTEMPT` — input mencurigakan di form login.
  - `VIEW_DOCUMENT` — staf membuka KTP/SIM pelanggan.
  - `SYSTEM_MAINTENANCE` — hasil pembersihan otomatis.
- **Cara kerja:** sistem otomatis menyimpan pelaku, waktu, IP, dan keterangan setiap kali tindakan terjadi. Admin hanya bisa membaca, tidak bisa mengedit log.

### Maz Bot — “Monitoring Maz Bot”
- **Fungsi:** memantau percakapan chatbot AI dengan pelanggan.
- **Fitur:** kartu **Total Sesi Chat**, **Diselesaikan AI**, **Dialihkan ke WA**, filter status, cari isi pesan atau balasan.
- **Cara kerja:** dari sini admin tahu pertanyaan apa yang sering muncul dan seberapa sering bot perlu meneruskan pelanggan ke WhatsApp admin.

### Pesan Masuk
- **Fungsi:** kotak masuk dari form kontak publik.
- **Fitur:** kartu **Total Pesan**, **Belum Dibaca**, **Selesai Ditangani**, filter status (Baru, Dibaca, Selesai) dan topik (Pilihan mobil, Pesanan saya, Kerja sama, Lainnya), ubah status dengan catatan admin, hapus. Badge angka di sidebar menunjukkan pesan yang belum dibaca.

### Pengaturan (akun staf)
- Ubah profil dan kata sandi, keluarkan sesi di perangkat lain, buat ulang recovery code 2FA, dan ganti aplikasi Authenticator (rotasi TOTP).

---

## 5. Alur data: dari satu pembayaran ke halaman admin

```
Pelanggan kirim bukti bayar
        ↓
Kasir klik “Terima pembayaran”
        ↓
Pembayaran → Lunas (waktu verifikasi dicatat)
Pesanan    → Dikonfirmasi
Audit Log  → UPDATE · pembayaran · “Menerima pembayaran [kode] sebesar Rp… via …”
        ↓
Admin melihat:
  • Dashboard: batang hari ini naik, lingkaran Dikonfirmasi bertambah,
    Transaksi Terbaru dan Log Aktivitas Terbaru ikut berubah
  • Laporan: masuk ke Pendapatan Kotor dan Rincian Transaksi
  • Audit Log: bisa dicari dengan kode booking
```

Kalimat ringkas kalau ditanya: *“Admin tidak memasukkan data dua kali. Semua angka di dashboard dan laporan dihitung langsung dari transaksi yang dikerjakan kasir dan pelanggan.”*

---

## 6. Bahan tanya jawab juri

**Bagaimana halaman admin dilindungi?**
Rute `/admin` hanya bisa diakses akun berperan admin. Kasir yang mencoba masuk akan ditolak. Login staf memakai 2FA TOTP lewat aplikasi Authenticator, percobaan login dibatasi, dan login yang gagal tercatat di Audit Log.

**Apa beda Dashboard dan Laporan?**
Dashboard untuk pemantauan cepat: tren pendapatan harian, status pesanan, antrean pekerjaan. Laporan untuk pembukuan: periode bebas, rincian per transaksi dan per servis, bisa diekspor dan dicetak.

**Kenapa perlu Audit Log di aplikasi UMKM?**
Pemilik rental sering tidak selalu di lokasi. Audit Log menjawab “siapa melakukan apa, kapan” — misalnya siapa yang menerima pembayaran atau membuka dokumen pelanggan. Ini juga membantu kalau ada selisih kas.

**Bagaimana dengan privasi KTP/SIM?**
File disimpan terenkripsi dan baru didekripsi saat dibuka. Hanya pemilik dokumen dan staf yang bisa membukanya, tanpa cache browser. Setiap kali staf membuka dokumen, tercatat sebagai `VIEW_DOCUMENT` lengkap dengan email staf dan pemilik dokumen. File fisik dihapus otomatis 7 hari setelah sewa terakhir pelanggan selesai, kecuali masih ada pesanan aktif atau refund yang diproses.

**Bagaimana kalau dua admin mengedit unit yang sama?**
Setiap unit punya nomor versi. Penyimpanan yang datang belakangan dengan versi lama ditolak dan admin diminta memuat ulang.

**Bagaimana servis memengaruhi pemesanan?**
Unit yang dicatat masuk bengkel berstatus maintenance dan tidak tersedia di katalog. Unit yang sedang disewa tidak bisa dimasukkan ke bengkel. Biaya servis otomatis mengurangi laba di laporan.

**Apakah grafik memakai library?**
Tidak. Batang grafik dan lingkaran status dibuat dengan HTML dan CSS, interaksinya dengan JavaScript ringan. Tooltip muncul saat hover atau fokus keyboard, dan label aksesibel tersedia untuk pembaca layar.

**Admin bisa mengerjakan tugas kasir?**
Bisa. Admin punya akses ke Panel Kasir (tombol **Panel Kasir** di Akses Cepat), sedangkan kasir tidak bisa membuka halaman admin.

**Apa dampaknya untuk SDG 8?**
UMKM rental yang tadinya mencatat di buku atau spreadsheet bisa memantau pendapatan, biaya servis, dan kinerja staf secara langsung. Keputusan seperti unit mana yang perlu ditambah bisa diambil dari data **Unit Terlaris** dan laporan laba.

---

## 7. Hal yang perlu diwaspadai saat rekaman

- **Angka dashboard dan laporan bisa berbeda tipis.** Grafik dashboard memakai waktu verifikasi kasir, sedangkan Pendapatan Kotor di Laporan memakai waktu bayar pelanggan. Jangan membandingkan dua angka itu di video.
- **Laba Bersih bisa merah (negatif)** kalau data servis seeder lebih besar dari pendapatan. Cek dulu. Kalau negatif, cukup sebut “ringkasan finansial” tanpa menyorot angkanya.
- **Audit Log tidak menemukan apa-apa?** Pastikan kode booking ditempel utuh tanpa spasi, filter aksi dan tabel kosong, lalu klik **Terapkan**. Cadangan: entri yang sama juga muncul di **Log Aktivitas Terbaru** di bawah Dashboard.
- **Grafik tidak naik?** Dashboard belum dimuat ulang setelah Fauzi selesai. Muat ulang, lalu klik **7 hari** lagi.
- Jangan mengubah peran, menonaktifkan, atau mereset 2FA akun demo saat rekaman, karena juri mungkin memakai akun yang sama.
