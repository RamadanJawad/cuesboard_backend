<?php

namespace App\Services\Notifications;

use App\Jobs\PersistDatabaseNotificationJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class DatabaseNotificationService
{
    /**
     * Queue an event for unique recipients. The callback is run only after the
     * surrounding business transaction commits; enqueue errors are logged so
     * they cannot turn an already-committed business operation into a failure.
     *
     * @param iterable<int|string|User> $recipients
     * @param array{title:string,body:string} $en
     * @param array{title:string,body:string} $ar
     */
    public function dispatch(
        iterable $recipients,
        string $event,
        array $en,
        array $ar,
        ?string $actionType,
        int|string|null $actionId,
        string $transitionKey,
        ?int $actorUserId = null,
    ): void {
        $candidateRecipientIds = collect($recipients)
            ->map(fn (User|int|string $recipient) => $recipient instanceof User ? $recipient->getKey() : $recipient)
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $actorUserId !== null && $id === $actorUserId)
            ->unique()
            ->values();

        $recipientIds = $candidateRecipientIds->intersect(
            User::query()->whereIn('id', $candidateRecipientIds)->where('is_placeholder', false)
                ->pluck('id')->map(fn ($id) => (int) $id),
        )->values();

        if ($recipientIds->isEmpty()) {
            return;
        }

        foreach ($recipientIds->chunk(100) as $chunk) {
            $ids = $chunk->all();
            $key = $transitionKey;

            DB::afterCommit(function () use ($ids, $event, $en, $ar, $actionType, $actionId, $key): void {
                try {
                    PersistDatabaseNotificationJob::dispatch(
                        $ids,
                        $event,
                        $en,
                        $ar,
                        $actionType,
                        $actionId,
                        $key,
                    )->afterCommit();
                } catch (Throwable $exception) {
                    Log::error('Unable to enqueue database notification persistence job after commit.', [
                        'event' => $event,
                        'transition_key' => $key,
                        'recipient_user_ids' => $ids,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            });
        }
    }

    /** @param iterable<int|string|User> $recipients */
    public function dispatchSimple(
        iterable $recipients,
        string $event,
        string $enTitle,
        string $enBody,
        string $arTitle,
        string $arBody,
        ?string $actionType,
        int|string|null $actionId,
        string $transitionKey,
        ?int $actorUserId = null,
    ): void {
        $this->dispatch(
            $recipients,
            $event,
            ['title' => $enTitle, 'body' => $enBody],
            ['title' => $arTitle, 'body' => $arBody],
            $actionType,
            $actionId,
            $transitionKey,
            $actorUserId,
        );
    }
}
