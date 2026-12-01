<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class Notifier
{
    public function __construct(private StaffDirectory $directory) {}

    /**
     * @param  User|iterable<User>  $users
     * @param  array<string, mixed>  $related
     * @param  array<string, string>  $links  extra email links, label => URL
     */
    public function send(User|iterable $users, string $category, string $title, string $message, ?string $url = null, array $related = [], bool $mail = false, ?User $except = null, array $links = []): void
    {
        $recipients = Collection::wrap($users instanceof User ? [$users] : $users)
            ->filter()
            ->unique('id')
            ->reject(fn (User $u) => $except && $u->is($except));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new SystemNotification($category, $title, $message, $url, $related, $mail, $links));
        }
    }

    /**
     * Notify every active holder of a permission (optionally for a campus).
     *
     * @param  array<string, mixed>  $related
     * @param  array<string, string>  $links
     */
    public function toPermission(string $permission, ?int $campusId, string $category, string $title, string $message, ?string $url = null, array $related = [], bool $mail = false, ?User $except = null, array $links = []): void
    {
        $this->send($this->directory->withPermission($permission, $campusId), $category, $title, $message, $url, $related, $mail, $except, $links);
    }
}
