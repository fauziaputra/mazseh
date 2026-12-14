<x-auth-shell
    title="Aktivasi Akun Nonaktif | MAZSEH"
    heading="Akun Anda sedang nonaktif"
    intro="Akun dinonaktifkan sementara karena tidak ada aktivitas selama 30 hari."
    :tabs="false"
>
    @if(session('status'))
        <div class="notice success error-summary" role="status">
            <x-icon name="check" />
            <span>{{ session('status') }}</span>
        </div>
    @endif

    <div class="notice warning error-summary" role="note" style="align-items:flex-start;">
        <x-icon name="mail" />
        <div>
            <strong>Tautan aktivasi dikirim ke {{ $maskedEmail }}</strong>
            <p class="small" style="color:inherit; margin-top:4px;">
                Buka kotak masuk email Anda dan klik tautan aktivasi (berlaku <strong>30 menit</strong>, <strong>sekali pakai</strong>).
                Setelah akun aktif kembali, Anda akan diarahkan ke halaman masuk untuk login dengan aman.
            </p>
        </div>
    </div>

    <form action="{{ route('account.reactivate.resend') }}" method="POST">
        @csrf
        <button type="submit" class="btn btn-primary wfull">Kirim Ulang Tautan Aktivasi</button>
    </form>

    @if($cooldownSeconds > 0)
        <p class="small muted text-center" style="margin-top:12px;" id="reactivation-cooldown-wrap">
            Belum menerima email? Anda dapat mengirim ulang dalam <strong id="reactivation-cooldown">{{ $cooldownSeconds }}</strong> detik.
        </p>
    @else
        <p class="small muted text-center" style="margin-top:12px;">
            Belum menerima email? Periksa folder Spam/Promosi atau klik tombol di atas untuk mengirim ulang tautan baru.
        </p>
    @endif

    <p class="auth-switch">
        Sudah mengaktifkan akun? <a href="{{ route('login') }}" data-preload class="auth-link">Kembali ke halaman masuk</a>
    </p>

    @if($cooldownSeconds > 0)
        @push('scripts')
        <script>
            (function () {
                const counter = document.getElementById('reactivation-cooldown');
                const wrap = document.getElementById('reactivation-cooldown-wrap');
                if (!counter || !wrap) return;
                let remaining = Number.parseInt(counter.textContent || '0', 10);
                if (!Number.isFinite(remaining) || remaining <= 0) return;

                const timer = window.setInterval(() => {
                    remaining -= 1;
                    if (remaining <= 0) {
                        window.clearInterval(timer);
                        wrap.textContent = 'Belum menerima email? Klik tombol di atas untuk mengirim ulang tautan baru.';
                        return;
                    }
                    counter.textContent = String(remaining);
                }, 1000);

                window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
            })();
        </script>
        @endpush
    @endif
</x-auth-shell>
