<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kode Verifikasi Login (OTP) MAZSEH</title>
</head>
<body style="margin:0; padding:24px 12px; background-color:#f1f5f9; font-family:Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; color:#0f172a; line-height:1.6;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; margin:0 auto; background-color:#ffffff; border-radius:16px; overflow:hidden; border:1px solid #e2e8f0;">
        <tr>
            <td style="background-color:#0f172a; padding:24px 32px;">
                <span style="font-size:22px; font-weight:800; font-style:italic; letter-spacing:-0.5px; color:#ffffff;">MAZ<span style="color:#f97316;">SEH</span></span>
                <p style="margin:4px 0 0; font-size:12px; letter-spacing:0.12em; text-transform:uppercase; color:#94a3b8;">Verifikasi Dua Faktor (2FA)</p>
            </td>
        </tr>
        <tr>
            <td style="padding:32px;">
                <h1 style="margin:0 0 12px; font-size:20px; font-weight:700; color:#0f172a;">Halo, {{ $user->name }}</h1>
                <p style="margin:0 0 18px; font-size:15px; color:#334155;">
                    Kami menerima permintaan masuk ke akun <strong>MAZSEH</strong> Anda (<strong>{{ $user->email }}</strong>). Masukkan kode verifikasi 6 digit berikut pada halaman verifikasi untuk melanjutkan:
                </p>

                <div style="margin:0 0 22px; padding:20px 24px; background-color:#f8fafc; border:1px solid #cbd5e1; border-radius:12px; text-align:center;">
                    <span style="display:inline-block; font-family:'Courier New', Courier, monospace; font-size:32px; font-weight:700; letter-spacing:8px; color:#0f172a;">{{ $otpCode }}</span>
                </div>

                <div style="padding:14px 16px; background-color:#fff7ed; border-left:4px solid #f97316; border-radius:8px; margin-bottom:20px;">
                    <p style="margin:0; font-size:13px; color:#9a3412;">
                        <strong>Penting:</strong> Kode ini berlaku selama <strong>{{ $expiresInMinutes }} menit</strong> dan hanya dapat dicoba maksimal <strong>5 kali</strong>. Setelah 5 kali salah coba, kode akan otomatis hangus.
                    </p>
                </div>

                <p style="margin:0; font-size:13px; color:#64748b;">
                    <strong>Peringatan keamanan:</strong> Jangan pernah membagikan kode ini kepada siapa pun, termasuk pihak yang mengaku dari MAZSEH. Jika bukan Anda yang mencoba masuk, segera ubah kata sandi akun Anda.
                </p>
            </td>
        </tr>
        <tr>
            <td style="padding:20px 32px; background-color:#f8fafc; border-top:1px solid #e2e8f0; font-size:12px; color:#64748b;">
                &copy; {{ date('Y') }} MAZSEH &bull; Email otomatis keamanan autentikasi. Mohon tidak membalas email ini.
            </td>
        </tr>
    </table>
</body>
</html>
