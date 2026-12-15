# MAZSEH — Panduan Logo (ringkas)

## 1. Logo
- **Ide**: gantungan kunci sewa yang miring 14° ke depan dengan huruf M di dalamnya — momen serah kunci yang langsung melaju.
- **Versi**: horizontal (utama) · bertumpuk · simbol saja · versi kecil untuk ukuran ≤ 32 px.
- **File** (`resources/brand/logo/`):

| File | Pakai untuk |
|---|---|
| `mazseh-logo-horizontal.svg` | Utama, di latar terang |
| `mazseh-logo-horizontal-dark.svg` | Latar gelap / navy |
| `mazseh-logo-horizontal-black.svg` · `-white.svg` | Cetak satu warna, stempel, emboss |
| `mazseh-logo-stacked.svg` · `-dark.svg` | Ruang sempit tinggi: poster, banner vertikal, stiker |
| `mazseh-symbol.svg` · `-black` · `-white` | Simbol saja: avatar, pola, gantungan kunci |
| `mazseh-symbol-small.svg` · `-small-black` | Ukuran ≤ 32 px (M dan lubang diperbesar) |

Ikon situs ada di `public/` (`favicon.ico`, `favicon.svg`, `apple-touch-icon.png`, `icon-192/512.png`,
`maskable-512.png`, `site.webmanifest`); ikon aplikasi dan avatar 512 px di `resources/brand/web/`.
Papan presentasi dan mockup: `resources/brand/presentasi/`.

## 2. Ruang bebas
Sisakan ruang kosong minimal **setinggi huruf M di dalam tag** di semua sisi logo. Ruang ini ikut membesar/mengecil
bersama logo.

## 3. Ukuran minimum
| Versi | Layar | Cetak |
|---|---|---|
| Horizontal | 110 px lebar | 30 mm lebar |
| Simbol | 16 px (pakai `-small`) | 6 mm |

## 4. Warna
| Nama | HEX | RGB | CMYK (perkiraan) | Pantone (perkiraan) |
|---|---|---|---|---|
| Oranye MAZSEH | `#f97316` | 249 115 22 | 0 54 91 2 | 1505 C |
| Navy MAZSEH | `#0f172a` | 15 23 42 | 64 45 0 84 | 5395 C |

Nilai CMYK dan Pantone adalah perkiraan; minta percetakan mencocokkan dengan proof sebelum cetak massal.
Tombol berteks putih di situs memakai oranye lebih gelap `#d1440c` demi kontras teks — itu warna UI, bukan warna logo.

**Pasangan logo–latar yang boleh**: warna penuh di putih · versi `-dark` di navy · putih di oranye atau navy ·
hitam di putih. Di atas foto, pakai versi putih/hitam di area yang tenang.

## 5. Tipografi
- Tulisan MAZSEH digambar ulang sebagai path dari **Inter** berat 850, miring 14° (rasio 1:4), jarak huruf −0,056 em.
  Inter berlisensi SIL Open Font License, boleh dipakai untuk logo.
- Teks situs memakai Inter (`public/assets/inter-latin.woff2`).

## 6. Jangan
Jangan menarik/memampatkan · jangan mengganti warna di luar palet · jangan memutar atau mengubah kemiringan ·
jangan menambah bayangan, garis tepi, gradasi atau efek · jangan mengubah susunan atau ukuran relatif simbol dan
tulisan · jangan menaruh di latar ramai tanpa wadah · jangan mengetik ulang MAZSEH dengan font lain — pakai file SVG.

## 7. Catatan
- Sebelum dipakai resmi (merek dagang, cetak besar), lakukan pengecekan merek dagang ke PDKI/DJKI dan pencarian gambar
  terbalik; kemiripan dengan merek lain tidak bisa dijamin tidak ada.
- Master dibuat dengan `resources/brand/build_kit.py` (Python + fontTools, butuh instance Inter 850 bernama
  `inter-850.ttf` di folder yang sama). Simbol di situs ada di `resources/views/components/brand-symbol.blade.php`.
