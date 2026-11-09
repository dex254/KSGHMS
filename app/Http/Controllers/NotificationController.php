<?php

namespace App\Http\Controllers;

use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->query('filter', 'all');

        return view('notifications', [
            'notifications' => $request->user()->notifications()
                ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
                ->when($filter === 'read', fn ($q) => $q->whereNotNull('read_at'))
                ->paginate(20)->withQueryString(),
            'unreadCount' => $request->user()->unreadNotifications()->count(),
            'filter' => $filter,
            'types' => SystemNotification::TYPES,
        ]);
    }

    /**
     * Open a notification: mark it read and go to the related page. The
     * target page performs its own permission checks.
     */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;
        $sameHost = $url && parse_url($url, PHP_URL_HOST) === parse_url(config('app.url'), PHP_URL_HOST) || ($url && parse_url($url, PHP_URL_HOST) === $request->getHost());

        return $sameHost ? redirect()->to($url) : redirect()->route('notifications');
    }

    public function markRead(Request $request, string $id): RedirectResponse
    {
        $request->user()->notifications()->findOrFail($id)->markAsRead();

        return back()->with('status', 'Notification marked as read.');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'All notifications marked as read.');
    }
}
