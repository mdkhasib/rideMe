<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** In-app notification stored in the database. Push delivery is added by a channel later. */
class AppNotification extends Notification
{
    public function __construct(public string $type, public string $title, public string $body, public array $data = []) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => $this->type, 'title' => $this->title, 'body' => $this->body, 'data' => $this->data];
    }
}
