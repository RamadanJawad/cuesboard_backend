<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\DatabaseEventNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PersistDatabaseNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 30;

    public array $backoff = [10, 30, 60, 180];

    /** @param list<int> $recipientUserIds @param array{title:string,body:string} $en @param array{title:string,body:string} $ar */
    public function __construct(
        public readonly array $recipientUserIds,
        public readonly string $event,
        public readonly array $en,
        public readonly array $ar,
        public readonly ?string $actionType,
        public readonly int|string|null $actionId,
        public readonly string $transitionKey,
    ) {
        $this->onConnection('database');
    }

    public function handle(): void
    {
        foreach (array_chunk(array_values(array_unique(array_map('intval', $this->recipientUserIds))), 100) as $recipientIds) {
            $users = User::query()->whereIn('id', $recipientIds)->where('is_placeholder', false)->get()->keyBy('id');

            foreach ($recipientIds as $recipientId) {
                $user = $users->get($recipientId);
                if (! $user) {
                    continue;
                }

                $notification = new DatabaseEventNotification(
                    $this->event,
                    $this->en,
                    $this->ar,
                    $this->actionType,
                    $this->actionId,
                    $this->transitionKey,
                    $recipientId,
                );

                try {
                    // DatabaseEventNotification only exposes Laravel's database channel.
                    $user->notify($notification);
                } catch (QueryException $exception) {
                    if (! $this->alreadyPersisted($user, $notification)) {
                        throw $exception;
                    }
                }
            }
        }
    }

    public function failed(?\Throwable $exception): void
    {
        Log::critical('Database notification persistence job failed after all retries.', [
            'event' => $this->event,
            'transition_key' => $this->transitionKey,
            'recipient_user_ids' => $this->recipientUserIds,
            'exception' => $exception?->getMessage(),
        ]);
    }

    private function alreadyPersisted(User $user, DatabaseEventNotification $notification): bool
    {
        $existing = $user->notifications()->whereKey($notification->id)->first();

        return $existing !== null
            && $existing->type === $this->event
            && data_get($existing->data, 'event') === $this->event
            && data_get($existing->data, 'en') === ['title' => $this->en['title'], 'body' => $this->en['body']]
            && data_get($existing->data, 'ar') === ['title' => $this->ar['title'], 'body' => $this->ar['body']]
            && data_get($existing->data, 'action_type') === $this->actionType
            && data_get($existing->data, 'action_id') === $this->actionId;
    }
}
