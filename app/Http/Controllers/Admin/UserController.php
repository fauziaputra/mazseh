<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\DocumentPelanggan;
use App\Models\User;
use App\Notifications\DocumentVerificationStatusNotification;
use App\Services\AccountLifecycleService;
use App\Services\ActivityLogService;
use App\Services\DocumentRetentionService;
use App\Services\TransaksiService;
use App\Services\TwoFactorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * Peran yang dapat diberikan ke pengguna.
     *
     * @var array<string, string>
     */
    public const ROLES = [
        'pelanggan' => 'Pelanggan',
        'kasir' => 'Kasir',
        'admin' => 'Admin',
    ];

    public function __construct(
        public ActivityLogService $activityLog,
        public AccountLifecycleService $accountLifecycle,
        public TwoFactorService $twoFactor,
    ) {}

    /**
     * Daftar pengguna dengan filter peran, pencarian, status nonaktif, dan antrean verifikasi dokumen.
     */
    public function index(Request $request): View
    {
        $requestedRole = (string) ($request->query('role') ?: $request->query('peran', ''));
        $role = array_key_exists($requestedRole, self::ROLES) ? $requestedRole : null;
        $onlyPendingDocuments = $request->boolean('dokumen');
        $onlyInactive = $request->query('status') === 'nonaktif';
        $search = trim((string) $request->query('q', ''));

        $users = User::with('dokumenPelanggan')
            ->withCount('transaksi')
            ->when($role, fn (Builder $query, string $role) => $query->where('role', $role))
            ->when($onlyPendingDocuments, fn (Builder $query) => $query->whereHas('dokumenPelanggan', fn (Builder $doc) => $doc->where('status_verifikasi', 'menunggu_validasi')))
            ->when($onlyInactive, fn (Builder $query) => $query->whereNotNull('deactivated_at'))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $inner) use ($search): void {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            }))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'role' => $role,
            'search' => $search,
            'onlyPendingDocuments' => $onlyPendingDocuments,
            'onlyInactive' => $onlyInactive,
            'roles' => self::ROLES,
            'pendingDocumentCount' => DocumentPelanggan::where('status_verifikasi', 'menunggu_validasi')->count(),
            'inactiveUserCount' => User::whereNotNull('deactivated_at')->count(),
        ]);
    }

    /**
     * Tampilkan form tambah pengguna baru.
     */
    public function create(): View
    {
        return view('admin.users.create');
    }

    /**
     * Simpan akun pengguna baru dan catat ke audit log.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = new User;
        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'city' => $validated['city'] ?? null,
            'address' => $validated['address'] ?? null,
            'sim_number' => $validated['sim_number'] ?? null,
        ]);
        $user->forceFill([
            'role' => $validated['role'],
            'last_activity_at' => now(),
        ])->save();

        $this->activityLog->log(
            'users',
            'INSERT',
            "Membuat akun pengguna baru {$user->email} dengan role {$user->role}.",
            $request->user()?->id
        );

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Akun pengguna baru berhasil dibuat.');
    }

    /**
     * Tampilkan form ubah data pengguna.
     */
    public function edit(int $id): View
    {
        $user = User::with('dokumenPelanggan')->findOrFail($id);

        return view('admin.users.edit', compact('user'));
    }

    /**
     * Perbarui data pengguna dengan proteksi agar admin tidak menurunkan perannya sendiri.
     */
    public function update(UpdateUserRequest $request, int $id): RedirectResponse
    {
        $targetUser = User::findOrFail($id);
        $validated = $request->validated();

        if ($targetUser->id === $request->user()?->id && $validated['role'] !== 'admin') {
            return back()->with('error', 'Anda tidak dapat menurunkan role akun Admin Anda sendiri.');
        }

        $targetUser->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'city' => $validated['city'] ?? null,
            'address' => $validated['address'] ?? null,
            'sim_number' => $validated['sim_number'] ?? null,
        ]);

        if (filled($validated['password'] ?? null)) {
            $targetUser->password = Hash::make((string) $validated['password']);
        }

        $targetUser->role = $validated['role'];
        $targetUser->save();

        $this->activityLog->log(
            'users',
            'UPDATE',
            "Memperbarui data pengguna {$targetUser->email} (role: {$targetUser->role}).",
            $request->user()?->id
        );

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Data pengguna berhasil diperbarui.');
    }

    /**
     * Hapus akun pengguna dengan proteksi agar admin tidak menghapus dirinya sendiri.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $targetUser = User::findOrFail($id);

        if ($targetUser->id === $request->user()?->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif.');
        }

        $email = $targetUser->email;
        $targetUser->delete();

        $this->activityLog->log(
            'users',
            'DELETE',
            "Menghapus akun pengguna {$email}.",
            $request->user()?->id
        );

        return back()->with('success', 'Akun pengguna berhasil dihapus.');
    }

    /**
     * Ubah peran pengguna secara cepat (kompatibilitas rute legacy).
     */
    public function updateRole(Request $request, int $id): RedirectResponse
    {
        $user = User::findOrFail($id);

        if ($user->is($request->user())) {
            return back()->with('error', 'Anda tidak dapat mengubah peran akun Anda sendiri.');
        }

        $validated = $request->validate(['role' => ['required', Rule::in(array_keys(self::ROLES))]]);
        $previousRole = $user->role;
        $user->forceFill(['role' => $validated['role']])->save();

        $this->activityLog->log(
            'users',
            'UPDATE',
            "Mengubah peran {$user->email} dari {$previousRole} menjadi {$validated['role']}.",
            $request->user()?->id
        );

        return back()->with('success', "Peran {$user->name} kini ".self::ROLES[$validated['role']].'.');
    }

    /**
     * Setujui atau tolak dokumen KTP & SIM pelanggan (kompatibilitas rute legacy).
     */
    public function verifyDocument(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::in(['disetujui', 'ditolak'])]]);
        $document = DocumentPelanggan::with('user')->where('user_id', $id)->firstOrFail();

        /** @var User $actor */
        $actor = $request->user();
        $status = $validated['status'];

        $document->update([
            'status_verifikasi' => $status,
            'verified_at' => $status === 'disetujui' ? now() : null,
            'verified_by' => $status === 'disetujui' ? $actor->id : null,
        ]);

        $this->activityLog->log(
            'document_pelanggan',
            'UPDATE',
            "Dokumen KTP/SIM {$document->user->email} {$status}.",
            $actor->id
        );

        if ($document->user) {
            $document->user->notify(new DocumentVerificationStatusNotification($status));
        }

        return back()->with('success', 'Dokumen '.$document->user->name.' '.($status === 'disetujui' ? 'disetujui.' : 'ditolak.'));
    }

    /**
     * Aktifkan atau nonaktifkan akun pengguna secara manual oleh Admin.
     */
    public function toggleStatus(Request $request, int $id): RedirectResponse
    {
        $targetUser = User::findOrFail($id);

        /** @var User $admin */
        $admin = $request->user();

        if ($targetUser->is($admin)) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        if ($targetUser->isDeactivated()) {
            $this->accountLifecycle->reactivateByAdmin($targetUser, $admin);

            return back()->with('success', "Akun {$targetUser->name} berhasil diaktifkan kembali.");
        }

        $this->accountLifecycle->deactivateAccount($targetUser, AccountLifecycleService::REASON_ADMIN, $admin->id);

        return back()->with('success', "Akun {$targetUser->name} berhasil dinonaktifkan.");
    }

    /**
     * Reset konfigurasi 2FA TOTP milik staf lain dan keluarkan seluruh sesi aktifnya.
     */
    public function resetTwoFactor(Request $request, int $id): RedirectResponse
    {
        $targetUser = User::findOrFail($id);

        /** @var User $admin */
        $admin = $request->user();

        if ($targetUser->is($admin)) {
            return back()->with('error', 'Anda tidak dapat mereset 2FA akun Anda sendiri dari sini; gunakan halaman Pengaturan.');
        }

        if (! $targetUser->usesTotpTwoFactor()) {
            return back()->with('error', 'Reset TOTP hanya berlaku untuk akun Admin dan Kasir.');
        }

        $this->twoFactor->resetTotp($targetUser, $admin->id, 'Admin '.$admin->email);

        return back()->with('success', "2FA TOTP milik {$targetUser->name} telah direset. Staf akan diminta setup ulang Authenticator pada login berikutnya.");
    }

    /**
     * Jalankan pembersihan otomatis (retensi dokumen KTP/SIM & siklus inaktivitas akun) dari Panel Admin.
     */
    public function runMaintenance(Request $request): RedirectResponse
    {
        $actorId = $request->user()?->id;
        $accountSummary = $this->accountLifecycle->processInactiveCustomers($actorId);
        $transaksiService = app(TransaksiService::class);
        $expiredSummary = $transaksiService->expireOverdueOrders();
        $reminderSummary = $transaksiService->sendPaymentReminders();

        if (class_exists(DocumentRetentionService::class)) {
            $docSummary = app(DocumentRetentionService::class)->purgeExpiredDocuments($actorId);

            return back()->with(
                'success',
                "Pembersihan otomatis selesai: {$docSummary['purged']} dokumen KTP/SIM dihapus, {$expiredSummary['expired']} pesanan kedaluwarsa dibatalkan, {$reminderSummary['reminded']} pengingat pembayaran dikirim, {$accountSummary['warned']} email peringatan H-7 terkirim, {$accountSummary['deactivated']} akun pelanggan dinonaktifkan."
            );
        }

        return back()->with(
            'success',
            "Pembersihan otomatis selesai: {$expiredSummary['expired']} pesanan kedaluwarsa dibatalkan, {$reminderSummary['reminded']} pengingat pembayaran dikirim, {$accountSummary['warned']} email peringatan H-7 terkirim, {$accountSummary['deactivated']} akun pelanggan dinonaktifkan."
        );
    }
}
