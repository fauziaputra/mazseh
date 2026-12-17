<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TransaksiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(public TransaksiService $transaksiService) {}

    /**
     * Tampilkan daftar riwayat notifikasi in-app milik pelanggan yang sedang login.
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->transaksiService->expireOverdueOrdersForUser($user->id);
        $this->transaksiService->sendPaymentRemindersForUser($user->id);
        $filter = (string) $request->query('filter', 'all');
        $onlyUnread = $filter === 'unread';

        $query = $onlyUnread
            ? $user->unreadNotifications()
            : $user->notifications();

        $notifications = $query->latest()->paginate(15)->withQueryString();
        $unreadCount = $user->unreadNotifications()->count();

        return view('customer.notifications.index', compact('notifications', 'unreadCount', 'onlyUnread'));
    }

    /**
     * Tandai satu notifikasi sebagai sudah dibaca dan (opsional) arahkan ke tautan tujuannya.
     */
    public function markAsRead(Request $request, string $id): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->where('id', $id)->firstOrFail();

        if ($notification->unread()) {
            $notification->markAsRead();
        }

        if ($request->boolean('open')) {
            $targetUrl = (string) ($notification->data['url'] ?? '');

            if ($this->isSafeInternalUrl($targetUrl)) {
                return redirect()->to($targetUrl);
            }
        }

        return back()->with('success', 'Notifikasi telah ditandai sudah dibaca.');
    }

    /**
     * Tandai seluruh notifikasi belum dibaca milik pelanggan sebagai sudah dibaca.
     */
    public function markAllAsRead(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Semua notifikasi telah ditandai sudah dibaca.');
    }

    /**
     * Pastikan URL tujuan notifikasi hanya mengarah ke path internal aplikasi (mencegah open redirect).
     */
    private function isSafeInternalUrl(string $url): bool
    {
        return $url !== ''
            && str_starts_with($url, '/')
            && ! str_starts_with($url, '//');
    }
}
