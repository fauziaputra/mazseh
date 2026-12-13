# MAZSEH

**MAZSEH** (*Manajemen Armada, Zona Sewa, & E-Rental Handal*) adalah aplikasi web penyewaan mobil berbasis Laravel 13. Aplikasi ini mencakup alur pemesanan mandiri oleh pelanggan, operasional harian kasir, hingga pengelolaan armada, servis bengkel, audit log, dan laporan keuangan oleh admin.

## Fitur Utama

### Publik & Pelanggan
- **Katalog & Cek Ketersediaan** (`/cars`): pencarian dan detail armada lengkap dengan tarif harian, spesifikasi unit, dan pengecekan bentrok jadwal berdasarkan tanggal sewa.
- **Checkout & Pemesanan** (`/checkout/{slug}`, `/orders`): pilihan layanan *Lepas Kunci* atau *Dengan Sopir* (+Rp200.000/hari), metode ambil di pool atau antar ke lokasi (dukungan titik koordinat GPS browser), serta unggah dokumen KTP dan SIM.
- **Pembayaran & Pesanan**: konfirmasi pembayaran via Transfer Bank atau QRIS beserta unggah bukti bayar, pelacakan status pesanan, cetak kuitansi, dan pengajuan pembatalan.
- **Asisten Chat AI** (`POST /ai-chat`): konsultasi armada dan cek ketersediaan jadwal *real-time* melalui Gemini Interactions API (*function calling*), lengkap dengan fallback mesin lokal berbasis database bila API key tidak diatur dan eskalasi langsung ke WhatsApp admin.

### Panel Kasir (`/kasir`)
Dapat diakses oleh peran `kasir` dan `admin`:
- **Verifikasi Pembayaran & Dokumen**: menyetujui/menolak bukti transfer pelanggan serta memvalidasi berkas KTP dan SIM.
- **Operasional Transaksi**: pencatatan booking *walk-in* (termasuk pembayaran tunai langsung lunas), serah-terima unit, pengembalian unit, pembatalan, dan cetak kuitansi.
- **Ubah Jadwal (*Reschedule*)**: perubahan tanggal/jam untuk pesanan yang sudah dikonfirmasi dan lunas (maksimal 2× per kode booking) dengan perhitungan selisih tarif atau antrean refund otomatis.
- **Proses Refund**: pencairan pengembalian dana untuk pesanan batal yang sudah lunas maupun kelebihan bayar hasil reschedule (Transfer Bank, Tunai di kasir, atau E-Wallet).

### Panel Admin (`/admin`)
Khusus peran `admin`:
- **Dashboard & Manajemen Armada**: ringkasan operasional, CRUD kategori dan katalog mobil dengan *optimistic locking* (kolom `versi`) untuk mencegah konflik pembaruan/pemesanan bersamaan.
- **Pemeliharaan Bengkel**: pencatatan servis unit yang otomatis menyinkronkan status ketersediaan armada (`maintenance` dan `tersedia`).
- **Manajemen Pengguna & Staf**: pengelolaan akun `pelanggan`, `kasir`, dan `admin` serta pengaturan akun staf (`/pengaturan`, termasuk keluar dari sesi perangkat lain).
- **Laporan Keuangan**: rekap pendapatan kotor, total refund, biaya pemeliharaan, dan laba bersih dengan filter tanggal, tampilan cetak, serta ekspor CSV.
- **Audit & Monitoring**: riwayat `log_activity` untuk perubahan data penting maupun percobaan akses mencurigakan, serta pemantauan riwayat `sesi_chat_ai`.

## Spesifikasi Teknis

- **Backend**: PHP 8.3+, Laravel 13 (`laravel/framework ^13.17`)
- **Database**: SQLite (default lokal) atau MySQL/MariaDB. Tabel domain utama: `users`, `document_pelanggan`, `kategori_mobil`, `katalog_mobil`, `transaksi`, `pembayaran`, `pemeliharaan`, `sesi_chat_ai`, `log_activity`.
- **Frontend**: Blade Templates, stylesheet kustom (`public/css/mazseh.css`), font lokal Inter, dan vanilla JavaScript.
- **Service Layer** (`app/Services/`): logika inti dipisahkan ke `TransaksiService`, `PemeliharaanService`, `LaporanService`, `AiChatbotService`, dan `ActivityLogService` dengan transaksi database dan *row/optimistic locking*.
- **Keamanan**:
  - RBAC berbasis middleware (`role`, `customer`).
  - Berkas sensitif (KTP, SIM, bukti bayar) disimpan di disk privat (`storage/app/private`) dan dilayani melalui `SecureFileController` khusus pemilik data atau staf.
  - Rate limiting pada login, registrasi, reset kata sandi, dan endpoint AI chat; mitigasi *timing attack* pada autentikasi; sanitasi *CSV formula injection* pada ekspor laporan; serta OWASP security headers (`SecurityHeaders`).

## Instalasi Lokal

### Prasyarat
- PHP >= 8.3 (dengan ekstensi standar Laravel serta driver PDO SQLite atau MySQL)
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
   - **SQLite (default)**: pastikan file `database/database.sqlite` ada (buat file kosong jika belum tersedia).
   - **MySQL/MariaDB**: ubah `DB_CONNECTION=mysql` beserta kredensial `DB_*` di `.env`.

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

## Konfigurasi Environment

Variabel khusus aplikasi yang tersedia di `.env.example`:

| Variabel | Keterangan | Default |
| --- | --- | --- |
| `APP_TIMEZONE` | Zona waktu aplikasi dan validasi jadwal | `Asia/Jakarta` |
| `GEMINI_API_KEY` | API key Google Gemini untuk chatbot. Jika kosong, chatbot otomatis memakai fallback lokal berbasis katalog. | *(kosong)* |
| `GEMINI_MODEL` | Model Gemini yang digunakan oleh `AiChatbotService` | `gemini-3.5-flash-lite` |
| `WHATSAPP_ADMIN_NUMBER` | Nomor WhatsApp CS format internasional tanpa `+` | `6285785180423` |
| `SESSION_SECURE_COOKIE` | Atur ke `true` saat aplikasi berjalan di HTTPS (produksi) | `false` |

## Akun & Data Demo

Menjalankan `php artisan db:seed` mengisi 4 kategori kendaraan, 6 unit armada awal, contoh transaksi lintas status, catatan pemeliharaan, sesi chat AI, audit log, serta akun berikut:

| Peran | Email | Kata Sandi | Area Utama |
| --- | --- | --- | --- |
| Admin | `admin@mazseh.demo` | `mazseh123` | `/admin`, `/kasir` |
| Kasir | `kasir@mazseh.demo` | `mazseh123` | `/kasir` |
| Pelanggan | `pelanggan@mazseh.demo` | `mazseh123` | `/`, `/orders` *(KTP/SIM disetujui)* |
| Pelanggan | `budi@gmail.com` | `mazseh123` | `/`, `/orders` *(KTP/SIM menunggu validasi)* |

## Pengujian & Pemformatan Kode

Suite pengujian menggunakan PHPUnit dan mencakup alur publik, pelanggan, operasional kasir & admin, service layer, chatbot AI, serta keamanan autentikasi/hardening:

```bash
composer test
# atau
php artisan test
```

Untuk merapikan gaya penulisan PHP sesuai standar proyek (Laravel Pint):

```bash
./vendor/bin/pint
```
