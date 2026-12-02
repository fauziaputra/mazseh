<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SesiChatAi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SesiChatAiController extends Controller
{
    /**
     * Tampilkan riwayat interaksi chatbot AI beserta ringkasan penyelesaian sesi.
     */
    public function index(Request $request): View
    {
        $statusSesi = (string) $request->query('status_sesi', '');
        $search = trim((string) $request->query('q', ''));

        $query = SesiChatAi::with('user')->orderByDesc('id_sesi');

        if (in_array($statusSesi, ['diselesaikan_ai', 'dialihkan_ke_wa'], true)) {
            $query->where('status_sesi', $statusSesi);
        }

        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search): void {
                $inner->where('pesan_pelanggan', 'like', "%{$search}%")
                    ->orWhere('balasan_ai', 'like', "%{$search}%");
            });
        }

        $stats = [
            'total' => SesiChatAi::count(),
            'diselesaikan_ai' => SesiChatAi::where('status_sesi', 'diselesaikan_ai')->count(),
            'dialihkan_ke_wa' => SesiChatAi::where('status_sesi', 'dialihkan_ke_wa')->count(),
        ];

        $chatSessions = $query->paginate(20)->withQueryString();

        return view('admin.chat-ai.index', compact('chatSessions', 'stats'));
    }
}
