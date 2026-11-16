<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AppNotification;

class Notifier
{
    public static function send(?User $user, string $type, string $title, string $body, array $data = []): void
    {
        $user?->notify(new AppNotification($type, $title, $body, $data));
    }
}
