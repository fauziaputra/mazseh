<?php

namespace App\Http\Controllers;

use App\Models\DocumentPelanggan;
use App\Models\User;
use App\Notifications\DocumentReuploadRequestedNotification;
use App\Notifications\DocumentVerificationStatusNotification;
use App\Services\DocumentSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(public DocumentSecurityService $documentSecurity) {}

    /**
     * Tampilkan form profil pelanggan beserta status dokumen identitas.
     */
    public function edit(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $document = $user->dokumenPelanggan;

        return view('customer.profile.edit', compact('user', 'document'));
    }

    /**
     * Simpan pembaruan data profil dan berkas dokumen KTP & SIM.
     */
    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'phone' => ['required', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'sim_number' => ['nullable', 'string', 'max:50'],
            'file_ktp' => ['nullable', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:3072'],
            'file_sim' => ['nullable', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:3072'],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'city' => $validated['city'] ?? null,
            'address' => $validated['address'] ?? null,
            'sim_number' => $validated['sim_number'] ?? null,
        ]);

        $uploadedKtp = $request->hasFile('file_ktp');
        $uploadedSim = $request->hasFile('file_sim');

        if ($uploadedKtp || $uploadedSim) {
            $doc = DocumentPelanggan::firstOrNew(['user_id' => $user->id]);

            if ($uploadedKtp) {
                $doc->file_ktp = $this->documentSecurity->storeEncryptedDocument($request->file('file_ktp'), $doc->file_ktp);
            }

            if ($uploadedSim) {
                $doc->file_sim = $this->documentSecurity->storeEncryptedDocument($request->file('file_sim'), $doc->file_sim);
            }

            $doc->status_verifikasi = 'menunggu_validasi';
            $doc->catatan_verifikasi = null;
            $doc->files_purged_at = null;
            $doc->verified_at = null;
            $doc->verified_by = null;
            $doc->save();

            $user->unreadNotifications()
                ->whereIn('type', [
                    DocumentReuploadRequestedNotification::class,
                    DocumentVerificationStatusNotification::class,
                ])
                ->update(['read_at' => now()]);
        }

        return back()->with('success', 'Data profil Anda berhasil diperbarui.');
    }
}
