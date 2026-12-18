# MAZSEH

**MAZSEH** (*Manajemen Armada, Zona Sewa, & E-Rental Handal*) adalah platform penyewaan mobil berbasis **Laravel 13** yang dibangun 100% dari nol untuk menjawab tantangan operasional harian UMKM rental mobil—mulai dari konsultasi armada berbasis AI, pemesanan mandiri pelanggan, keamanan dokumen identitas terenkripsi, operasional kasir anti-bentrok, hingga kontrol bengkel dan laporan laba bersih bagi pemilik usaha.

---

## Masalah Nyata UMKM Rental Mobil

1. **Pemesanan manual via WhatsApp** → respons lambat di luar jam kerja dan rawan *double booking* karena pengecekan jadwal dilakukan manual.
2. **Pelanggan mengirim foto KTP/SIM lewat chat** → file mentah rawan bocor, tidak terenkripsi, dan terus menumpuk di galeri/chat admin.
3. **Pesanan gantung (*hit-and-run*)** → unit terkunci oleh pesanan yang tidak pernah dibayar, menghambat calon penyewa lain.
4. **Pencatatan keuangan & servis bengkel manual** → pemilik sulit memantau unit yang sedang diservis serta menghitung laba bersih sebenarnya secara *real-time*.

---

## 5 Inovasi Pembeda MAZSEH vs Web Rental Biasa

### 1. Maz Bot — *AI Travel Concierge* Kontekstual
- **Memahami kebutuhan perjalanan nyata:** Bukan bot FAQ kaku—Maz Bot menganalisis kombinasi **budget + durasi + jumlah penumpang + medan jalan** (mis. rute perkotaan datar vs tanjakan seperti Dieng, Bromo, atau Tawangmangu).
- **Cek ketersediaan *real-time*:** Terhubung langsung ke database melalui ***function calling*** untuk mengecek bentrok jadwal unit secara akurat sebelum merekomendasikan armada.
- **Tahan gangguan (*resilient*):** Dilengkapi **multi-model fallback + *cooldown router*** (`GeminiModelRouter`) serta **mesin fallback lokal berbasis database** sehingga asisten tetap berfungsi meski API Gemini sedang limit, error, atau tanpa API key.
- **Privasi AI terjaga:** AI hanya membaca data katalog armada dan rentang tanggal ketersediaan—**tidak pernah mengirim data pribadi maupun KTP/SIM pelanggan ke layanan AI**.

### 2. Keamanan & Privasi KTP/SIM Berlapis
- **Pipeline privasi otomatis:** Foto KTP/SIM yang diunggah otomatis dikompresi, dibersihkan metadata **EXIF**-nya, dikonversi ke **WebP**, lalu **dienkripsi AES-256** di disk privat (`storage/app/private`) sehingga tidak pernah dapat diakses melalui URL publik.
- **Jejak audit akses dokumen:** Setiap kali staf membuka berkas KTP/SIM pelanggan melalui `SecureFileController`, sistem otomatis mencatatnya ke **Audit Log (`VIEW_DOCUMENT`)**.
- ***Auto-Purge* Retensi 7 Hari (Hybrid):** File fisik KTP/SIM otomatis dihapus 7 hari setelah transaksi selesai/tutup, sementara status **Terverifikasi** tetap dipertahankan agar pelanggan tidak perlu mengunggah ulang tanpa alasan.

### 3. 2FA Berbasis Peran & Siklus Hidup Akun Otomatis
- **Pelanggan:** Verifikasi **OTP Email 6 digit** sebelum sesi login aktif.
- **Staf (Kasir/Admin):** Wajib **TOTP Authenticator** dengan QR SVG yang digenerate **100% lokal** (tanpa API pihak ketiga), dilengkapi **8 *recovery codes*** sekali lihat, rotasi TOTP mandiri di `/pengaturan`, serta fitur ***Trusted Device*** (**12 jam / 1 shift** untuk staf, **24 jam** untuk pelanggan).
- **Siklus hidup akun otomatis:** Akun pelanggan yang tidak aktif selama **30 hari** otomatis dinonaktifkan (didahului email peringatan **H-7**), dan dapat diaktifkan kembali secara aman melalui ***signed URL* sekali pakai**.

### 4. Otomasi Operasional Anti-Bentrok
- ***Optimistic Locking* (kolom `versi`):** Mencegah *double booking* dan konflik pembaruan data ketika beberapa pengguna atau staf mengakses unit yang sama secara bersamaan.
- **GPS *Reverse Geocoding*:** Menggunakan OpenStreetMap Nominatim (dengan caching) untuk mengisi alamat antar/jemput otomatis dari koordinat lokasi pelanggan.
- ***Auto-Expire* & Pengingat Bayar:** Pesanan yang belum dibayar otomatis kedaluwarsa setelah **12 jam**, disertai pengingat **H-2 jam** dan notifikasi *in-app* (`/notifikasi`).
- ***Reschedule* Pintar (maks. 2×):** Perubahan jadwal transaksi lunas otomatis menghitung selisih tarif tambahan atau memasukkan kelebihan bayar ke antrean **Refund**.
- **Sinkronisasi Bengkel ↔ Katalog ↔ Laba Bersih:** Mencatat servis aktif otomatis mengunci status unit menjadi `maintenance` di katalog, dan total biaya bengkel langsung memotong perhitungan **laba bersih** pada laporan keuangan.

### 5. Performa Cepat & 100% *Custom* (Tanpa Template)
- **Dibangun dari nol:** Menggunakan **Laravel 13**, stylesheet CSS kustom (`public/css/mazseh.css`), font lokal **Inter**, dan identitas visual/brand kit sendiri tanpa bergantung pada template jadi.
- **Navigasi instan ala SPA:** Menerapkan ***hover prefetch*** dan ***View Transitions API*** agar perpindahan halaman terasa mulus dan cepat, dipadukan dengan optimasi serta kompresi gambar **WebP**.

---

## Ringkasan Fitur per Peran

### Publik & Pelanggan
- **Katalog & Cek Ketersediaan** (`/cars`): pencarian armada, detail spesifikasi, tarif harian, dan pengecekan bentrok jadwal sesuai tanggal sewa.
- **Checkout & Pemesanan** (`/checkout/{slug}`, `/orders`): opsi *Lepas Kunci* atau *Dengan Sopir* (+Rp200.000/hari), ambil di pool atau antar ke lokasi (GPS *reverse geocoding*), serta unggah dokumen KTP/SIM terenkripsi.
- **Pembayaran, Notifikasi & Profil**: konfirmasi Transfer Bank / QRIS beserta bukti bayar, pelacakan status, cetak kuitansi, pengajuan pembatalan, pusat notifikasi *in-app* (`/notifikasi`), serta manajemen profil & verifikasi berkas (`/profile`).
- **Maz Bot** (`POST /ai-chat`): konsultasi armada kontekstual + cek jadwal *real-time* + eskalasi langsung ke WhatsApp kasir/admin.

### Panel Kasir (`/kasir`)
Dapat diakses oleh peran `kasir` dan `admin`:
- **Verifikasi Pembayaran & Dokumen**: validasi bukti transfer/QRIS serta verifikasi KTP/SIM (termasuk fitur minta unggah ulang).
- **Operasional Transaksi**: pencatatan booking *walk-in* (termasuk pembayaran tunai langsung lunas), serah-terima unit, pengembalian unit, pembatalan, dan cetak kuitansi.
- **Ubah Jadwal (*Reschedule*) & Proses Refund**: penjadwalan ulang otomatis (maks. 2×) dan pencairan pengembalian dana via Transfer Bank, Tunai di kasir, atau E-Wallet.

### Panel Admin (`/admin`)
Khusus peran `admin`:
- **Dashboard & Manajemen Armada**: ringkasan operasional, CRUD kategori & katalog mobil dengan *optimistic locking* (`versi`).
- **Pemeliharaan Bengkel**: pencatatan servis armada yang otomatis menyinkronkan status `maintenance`/`tersedia` dan memotong laba bersih.
- **Manajemen Pengguna, Staf & Maintenance**: kelola akun `pelanggan`, `kasir`, `admin`, reset 2FA staf, pemicu manual rutinitas pemeliharaan (`/admin/maintenance/run`), serta pengaturan akun & rotasi TOTP (`/pengaturan`).
- **Laporan Keuangan**: rekap pendapatan kotor, total refund, biaya pemeliharaan, dan laba bersih dengan filter tanggal, tampilan cetak, serta ekspor CSV (dengan sanitasi *CSV formula injection*).
- **Audit, Monitoring AI & Kotak Masuk**: riwayat `log_activity` (termasuk `VIEW_DOCUMENT`), pemantauan `sesi_chat_ai`, serta pengelolaan pesan kontak (`/admin/pesan-kontak`).

---

## Spesifikasi Teknis

- **Backend:** PHP 8.3+, Laravel 13 (`laravel/framework ^13.17`), `pragmarx/google2fa ^9.1`, `bacon/bacon-qr-code ^3.1`.
- **Database:** SQLite (default lokal) atau MySQL/MariaDB. Tabel domain utama: `users`, `document_pelanggan`, `kategori_mobil`, `katalog_mobil`, `transaksi`, `pembayaran`, `pemeliharaan`, `sesi_chat_ai`, `log_activity`, `pesan_kontak`, `two_factor_email_codes`, `two_factor_trusted_devices`, `notifications`.
- **Frontend:** Blade Templates, CSS kustom (`public/css/mazseh.css`), font lokal Inter, vanilla JavaScript (*hover prefetch* & *View Transitions API*).
- **Service Layer (`app/Services/`):** Logika inti terpisah rapi ke `AiChatbotService`, `GeminiModelRouter`, `DocumentSecurityService`, `DocumentRetentionService`, `TwoFactorService`, `AccountLifecycleService`, `TransaksiService`, `RentalDateRangeService`, `ReverseGeocodingService`, `PemeliharaanService`, `LaporanService`, `ImageOptimizationService`, `CarImageService`, `PaymentProofService`, dan `ActivityLogService`.
- **Otomasi Scheduler & CLI Artisan (`routes/console.php`):**
  - `mazseh:expire-unpaid-orders` — berjalan setiap **15 menit** (auto-expire 12 jam & pengingat bayar H-2 jam).
  - `mazseh:purge-expired-documents` — berjalan harian pukul **02:00** (*auto-purge* file fisik KTP/SIM > 7 hari, mendukung `--dry-run`).
  - `mazseh:process-inactive-users` — berjalan harian pukul **02:30** (peringatan H-7 & nonaktifkan akun tidak aktif 30 hari).
  - `mazseh:reset-2fa {email}` — perintah darurat CLI untuk mereset TOTP staf dan mencabut seluruh sesi aktifnya.
- **Keamanan Tambahan:** RBAC middleware (`role`, `customer`), rate limiting berlapis (login, registrasi, lupa sandi, verifikasi 2FA, AI chat, reverse geocode, form kontak), mitigasi *timing attack* autentikasi, sanitasi *CSV formula injection*, serta OWASP security headers (`SecurityHeaders`).

---

## Instalasi Lokal

### Prasyarat
- PHP >= 8.3 (dengan ekstensi standar Laravel, GD/WebP, serta driver PDO SQLite atau MySQL)
- Composer
- Node.js & npm *(opsional, hanya diperlukan bila menjalankan `composer setup` atau build aset Vite)*

### Langkah Setup

1. Clone repositori dan pasang dependensi PHP:
   ```bash
   git clone <url-repositori>
   cd mazseh
   composer install
   ```

2. Salin file environment dan buat application key:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Siapkan database:
   - **SQLite (default):** pastikan file `database/database.sqlite` ada (buat file kosong jika belum tersedia).
   - **MySQL/MariaDB:** ubah `DB_CONNECTION=mysql` beserta kredensial `DB_*` di `.env`.

4. Jalankan migrasi dan seeder data awal:
   ```bash
   php artisan migrate --seed
   ```

5. Buat *symbolic link* untuk foto armada yang diunggah lewat panel admin:
   ```bash
   php artisan storage:link
   ```

6. Jalankan server pengembangan:
   ```bash
   php artisan serve
   ```
   Aplikasi dapat diakses di `http://localhost:8000`. Untuk menjalankan stack development Laravel sekaligus, gunakan `composer dev`.
   Untuk mengaktifkan tugas terjadwal (*auto-expire*, *auto-purge*, dan *inactive users*) secara lokal, jalankan:
   ```bash
   php artisan schedule:work
   ```

---

## Konfigurasi Environment

Variabel khusus aplikasi pada `.env.example`:

| Variabel | Keterangan | Default |
| --- | --- | --- |
| `APP_TIMEZONE` | Zona waktu aplikasi, jadwal sewa, dan scheduler | `Asia/Jakarta` |
| `GEMINI_API_KEY` | API key Google Gemini untuk Maz Bot. Jika kosong, otomatis memakai fallback lokal berbasis database. | *(kosong)* |
| `GEMINI_MODEL` | Model utama Gemini untuk `AiChatbotService` | `gemini-3.5-flash-lite` |
| `GEMINI_FALLBACK_MODELS` | Daftar model cadangan (dipisah koma) untuk *multi-model fallback* | `gemini-3.1-flash-lite,gemini-3.8-flash` |
| `GEMINI_THINKING_LEVEL` | Tingkat penalaran model Gemini | `low` |
| `GEMINI_TIMEOUT` | Batas waktu (detik) permintaan ke API Gemini | `8` |
| `GEMINI_MODEL_COOLDOWN_SECONDS` | Durasi *cooldown* (detik) saat sebuah model gagal/limit | `60` |
| `GEMINI_MAX_MODEL_ATTEMPTS` | Jumlah maksimal percobaan model per permintaan | `3` |
| `WHATSAPP_ADMIN_NUMBER` | Nomor WhatsApp Admin (format internasional tanpa `+`) | *(kosong)* |
| `WHATSAPP_KASIR_NUMBER` | Nomor WhatsApp Kasir/CS untuk eskalasi pelanggan | `6285785180423` |
| `TWO_FACTOR_DEMO_MODE` | Mode 2FA untuk akun demo: `off` (produksi ketat), `preview` (tampilkan kode 1-klik), `bypass` (lewati 2FA) | `off` |
| `TWO_FACTOR_DEMO_EMAILS` | Daftar email yang terkena `TWO_FACTOR_DEMO_MODE` | `admin@mazseh.demo,kasir@mazseh.demo,pelanggan@mazseh.demo` |
| `PAYMENT_EXPIRY_HOURS` | Batas waktu (jam) pembayaran sebelum pesanan otomatis kedaluwarsa | `12` |
| `PAYMENT_REMINDER_HOURS` | Jeda waktu (jam) sebelum batas bayar untuk mengirim pengingat | `2` |
| `SESSION_SECURE_COOKIE` | Atur ke `true` saat aplikasi berjalan di HTTPS (produksi) | `false` |

---

## Akun & Data Demo

Menjalankan `php artisan db:seed` mengisi 4 kategori kendaraan, 6 unit armada awal, contoh transaksi lintas status (menunggu bayar, dikonfirmasi, batal menunggu refund), catatan pemeliharaan bengkel, sesi chat AI, audit log, serta akun berikut:

| Peran | Email | Kata Sandi | Area Utama |
| --- | --- | --- | --- |
| Admin | `admin@mazseh.demo` | `mazseh123` | `/admin`, `/kasir`, `/pengaturan` |
| Kasir | `kasir@mazseh.demo` | `mazseh123` | `/kasir`, `/pengaturan` |
| Pelanggan | `pelanggan@mazseh.demo` | `mazseh123` | `/`, `/orders`, `/notifikasi` *(KTP/SIM disetujui)* |
| Pelanggan | `budi@gmail.com` | `mazseh123` | `/`, `/orders` *(KTP/SIM menunggu validasi)* |

---

## Pengujian & Pemformatan Kode

Suite pengujian menggunakan PHPUnit dan mencakup alur publik, pelanggan, operasional kasir & admin, service layer, chatbot AI, retensi dokumen, 2FA, siklus hidup akun, serta keamanan/hardening:

```bash
composer test
# atau
php artisan test
```

Untuk merapikan gaya penulisan PHP sesuai standar proyek (Laravel Pint):

```bash
./vendor/bin/pint
```
