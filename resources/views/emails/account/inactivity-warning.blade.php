<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Peringatan Inaktivitas Akun MAZSEH</title>
</head>
<body style="margin:0; padding:24px 12px; background-color:#f1f5f9; font-family:Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; color:#0f172a; line-height:1.6;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; margin:0 auto; background-color:#ffffff; border-radius:16px; overflow:hidden; border:1px solid #e2e8f0;">
        <tr>
            <td style="background-color:#0f172a; padding:24px 32px;">
                <span style="font-size:22px; font-weight:800; font-style:italic; letter-spacing:-0.5px; color:#ffffff;">MAZ<span style="color:#f97316;">SEH</span></span>
                <p style="margin:4px 0 0; font-size:12px; letter-spacing:0.12em; text-transform:uppercase; color:#94a3b8;">Keamanan Akun Pelanggan</p>
            </td>
        </tr>
        <tr>
            <td style="padding:32px;">
                <h1 style="margin:0 0 12px; font-size:20px; font-weight:700; color:#0f172a;">Halo, {{ $user->name }}</h1>
                <p style="margin:0 0 16px; font-size:15px; color:#334155;">
                    Kami mencatat bahwa akun <strong>MAZSEH</strong> Anda (<strong>{{ $user->email }}</strong>) belum memiliki aktivitas selama <strong>23 hari</strong> terakhir.
                </p>
                <p style="margin:0 0 20px; font-size:15px; color:#334155;">
                    Demi menjaga keamanan akun Anda, sistem akan menonaktifkan akun secara otomatis dalam <strong>{{ $daysRemaining }} hari</strong> ke depan apabila tidak ada aktivitas masuk.
                </p>

                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
                    <tr>
                        <td style="border-radius:10px; background-color:#f97316;">
                            <a href="{{ route('login') }}" style="display:inline-block; padding:13px 24px; font-size:15px; font-weight:700; color:#ffffff; text-decoration:none;">Masuk ke Akun MAZSEH</a>
                        </td>
                    </tr>
                </table>

                <div style="padding:14px 16px; background-color:#f8fafc; border-left:4px solid #0f172a; border-radius:8px; margin-bottom:20px;">
                    <p style="margin:0; font-size:13px; color:#475569;">
                        <strong>Tenang, data Anda tetap aman.</strong> Seluruh riwayat transaksi dan pembayaran Anda tidak akan dihapus meskipun akun dinonaktifkan sementara.
                    </p>
                </div>

                <p style="margin:0; font-size:13px; color:#64748b;">
                    Cukup masuk kembali ke halaman login sebelum batas waktu berakhir agar akun Anda tetap aktif seperti biasa.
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
