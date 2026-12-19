<?php

namespace App\Http\Controllers;

use App\Models\PesanKontak;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PageController extends Controller
{
    /**
     * Halaman Tentang Kami.
     */
    public function about(): View
    {
        $teamMembers = $this->buildTeamMembers();

        return view('public.pages.about', compact('teamMembers'));
    }

    /**
     * Susun daftar tim pengembang untuk halaman Tentang Kami.
     *
     * @return list<array{
     *     name: string,
     *     role: string,
     *     photo: string,
     *     photo_exists: bool,
     *     initials: string
     * }>
     */
    private function buildTeamMembers(): array
    {
        $members = [
            [
                'name' => 'Maria Atik Sunarti Ekowati, S.T., M.Kom',
                'role' => 'Dosen Pembimbing',
                'photo' => 'assets/team/dosen.webp',
                'initials' => 'MA',
            ],
            [
                'name' => 'Fauziadnan N.S',
                'role' => 'Backend',
                'photo' => 'assets/team/backend.webp',
                'initials' => 'FN',
            ],
            [
                'name' => 'Ahmad Dzaky M.S.',
                'role' => 'Frontend',
                'photo' => 'assets/team/frontend.webp',
                'initials' => 'AD',
            ],
            [
                'name' => 'Fajar Raffi Maulana',
                'role' => 'Asisten Frontend',
                'photo' => 'assets/team/asisten-frontend.webp',
                'initials' => 'FR',
            ],
        ];

        return array_map(static function (array $member): array {
            $member['photo_exists'] = is_file(public_path($member['photo']));

            return $member;
        }, $members);
    }

    /**
     * Halaman Kontak & Form Hubungi Kami.
     */
    public function contact(): View
    {
        return view('public.pages.contact');
    }

    /**
     * Tangani pengiriman form kontak.
     */
    public function submitContact(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'topic' => ['required', 'string', Rule::in(PesanKontak::ALLOWED_TOPICS)],
            'message' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        PesanKontak::create([
            'user_id' => Auth::id(),
            'nama' => trim($validated['name']),
            'email' => trim($validated['email']),
            'topik' => $validated['topic'],
            'pesan' => trim($validated['message']),
            'status' => 'baru',
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Terima kasih, '.$validated['name'].'! Pesan Anda telah kami terima dan tim kami akan segera membalas ke email Anda.');
    }

    /**
     * Halaman Syarat & Ketentuan Sewa.
     */
    public function terms(): View
    {
        return view('public.pages.terms');
    }

    /**
     * Halaman Kebijakan Privasi.
     */
    public function privacy(): View
    {
        return view('public.pages.privacy');
    }
}
