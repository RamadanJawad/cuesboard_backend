<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationUuid;
use Illuminate\Notifications\Notification;

/** This notification is intentionally synchronous; its only caller is the queued persistence job. */
class DatabaseEventNotification extends Notification
{
    /** @param array{title:string,body:string} $en @param array{title:string,body:string} $ar */
    public function __construct(
        public readonly string $event,
        public readonly array $en,
        public readonly array $ar,
        public readonly ?string $actionType,
        public readonly int|string|null $actionId,
        public readonly string $transitionKey,
        int|string $recipientId,
    ) {
        $this->id = NotificationUuid::forEvent($event, $transitionKey, $recipientId);
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->event;
    }

    public function toDatabase(object $notifiable): array
    {
        $data = [
            'event' => $this->event,
            'en' => ['title' => $this->en['title'], 'body' => $this->en['body']],
            'ar' => ['title' => $this->ar['title'], 'body' => $this->ar['body']],
        ];

        if ($this->actionType !== null) {
            $data['action_type'] = $this->actionType;
        }
        if ($this->actionId !== null) {
            $data['action_id'] = $this->actionId;
        }

        return $data;
    }
}
