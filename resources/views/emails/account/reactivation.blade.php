<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tautan Aktivasi Kembali Akun MAZSEH</title>
</head>
<body style="margin:0; padding:24px 12px; background-color:#f1f5f9; font-family:Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; color:#0f172a; line-height:1.6;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; margin:0 auto; background-color:#ffffff; border-radius:16px; overflow:hidden; border:1px solid #e2e8f0;">
        <tr>
            <td style="background-color:#0f172a; padding:24px 32px;">
                <span style="font-size:22px; font-weight:800; font-style:italic; letter-spacing:-0.5px; color:#ffffff;">MAZ<span style="color:#f97316;">SEH</span></span>
                <p style="margin:4px 0 0; font-size:12px; letter-spacing:0.12em; text-transform:uppercase; color:#94a3b8;">Aktivasi Kembali Akun</p>
            </td>
        </tr>
        <tr>
            <td style="padding:32px;">
                <h1 style="margin:0 0 12px; font-size:20px; font-weight:700; color:#0f172a;">Halo, {{ $user->name }}</h1>
                <p style="margin:0 0 16px; font-size:15px; color:#334155;">
                    Kami menerima permintaan untuk mengaktifkan kembali akun <strong>MAZSEH</strong> Anda (<strong>{{ $user->email }}</strong>) yang sebelumnya dinonaktifkan karena tidak aktif.
                </p>
                <p style="margin:0 0 22px; font-size:15px; color:#334155;">
                    Klik tombol di bawah ini untuk mengaktifkan akun Anda, lalu masuk kembali di halaman login:
                </p>

                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
                    <tr>
                        <td style="border-radius:10px; background-color:#f97316;">
                            <a href="{{ $reactivationUrl }}" style="display:inline-block; padding:13px 26px; font-size:15px; font-weight:700; color:#ffffff; text-decoration:none;">Aktifkan Akun Saya</a>
                        </td>
                    </tr>
                </table>

                <div style="padding:14px 16px; background-color:#fff7ed; border-left:4px solid #f97316; border-radius:8px; margin-bottom:20px;">
                    <p style="margin:0; font-size:13px; color:#9a3412;">
                        <strong>Penting:</strong> Tautan ini hanya berlaku selama <strong>{{ $expiresInMinutes }} menit</strong> dan hanya dapat digunakan <strong>satu kali</strong>. Setelah aktivasi berhasil, Anda akan diarahkan ke halaman login untuk masuk dengan aman.
                    </p>
                </div>

                <p style="margin:0 0 8px; font-size:13px; color:#475569;">
                    Jika tombol di atas tidak berfungsi, salin dan tempel tautan berikut ke peramban Anda:
                </p>
                <p style="margin:0 0 20px; font-size:12px; word-break:break-all; color:#1d4ed8; background-color:#f8fafc; padding:10px 12px; border-radius:8px; border:1px solid #e2e8f0;">
                    <a href="{{ $reactivationUrl }}" style="color:#1d4ed8; text-decoration:underline;">{{ $reactivationUrl }}</a>
                </p>

                <p style="margin:0; font-size:13px; color:#64748b;">
                    <strong>Catatan keamanan:</strong> Apabila Anda tidak merasa mencoba masuk ke akun MAZSEH, abaikan email ini dan segera ubah kata sandi Anda setelah akun diaktifkan.
                </p>
            </td>
        </tr>
        <tr>
            <td style="padding:20px 32px; background-color:#f8fafc; border-top:1px solid #e2e8f0; font-size:12px; color:#64748b;">
                &copy; {{ date('Y') }} MAZSEH &bull; Email otomatis keamanan akun. Mohon tidak membalas email ini.
            </td>
        </tr>
    </table>
</body>
</html>
