<?php

namespace App\Services\Organizer;

use App\Models\Organizer\Organizer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class OrganizerService
{
    public function getAuthenticatedUserOrganizer(User $authenticatedUser): ?Organizer
    {
        return $authenticatedUser->organizer()
            ->with(['country', 'user:id,timezone,is_organizer,organizer_profile_complete'])
            ->first();
    }

    /** Caller must hold the user row lock and an open transaction. */
    public function resolveIdentity(User $user): Organizer
    {
        $organizer = Organizer::withTrashed()->where('user_id', $user->id)->lockForUpdate()->first();
        if (!$organizer) {
            $organizer = Organizer::query()->create(['user_id' => $user->id]);
        } elseif ($organizer->trashed()) {
            $organizer->restore();
        }
        if (!$organizer->country_id || !$organizer->name || !$organizer->email || !$organizer->phone || !$organizer->getRawOriginal('logo') || !$organizer->established_at) {
            $user->forceFill(['organizer_profile_complete' => false]);
        }
        $user->forceFill(['is_organizer' => true])->save();
        return $organizer;
    }

    /**
     * @return array{organizer: Organizer, created: bool}
     */
    public function upsertProfile(User $authenticatedUser, array $data): array
    {
        $newFiles = [];
        $oldFiles = [];

        try {
            [$organizer, $created] = DB::transaction(function () use (
                $authenticatedUser,
                $data,
                &$newFiles,
                &$oldFiles,
            ): array {
                $user = User::query()
                    ->whereKey($authenticatedUser->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $organizer = Organizer::withTrashed()
                    ->where('user_id', $user->getKey())
                    ->lockForUpdate()
                    ->first();

                $created = $organizer === null;
                $organizer ??= $user->organizer()->make();
                $attributes = $data;
                $timezoneProvided = array_key_exists('timezone', $attributes);
                $timezone = $attributes['timezone'] ?? null;
                unset($attributes['timezone']);

                if (($data['logo'] ?? null) instanceof UploadedFile) {
                    $existingPath = $organizer->getRawOriginal('logo');
                    $organizer->setAttribute('logo', $data['logo']);
                    $path = $organizer->getAttributes()['logo'] ?? false;

                    if ($path === false) {
                        throw new RuntimeException('Unable to store organizer logo.');
                    }

                    $newFiles[] = $path;
                    $attributes['logo'] = $path;

                    if ($existingPath) {
                        $oldFiles[] = $existingPath;
                    }
                }

                if ($organizer->exists && $organizer->trashed()) {
                    $organizer->restore();
                }

                $organizer->fill($attributes)->save();

                $userAttributes = [
                    'organizer_profile_complete' => true,
                    'is_organizer' => true,
                ];

                if ($timezoneProvided) {
                    $userAttributes['timezone'] = $timezone;
                }

                $user->forceFill($userAttributes)->save();

                return [$organizer->refresh()->load(['country', 'user:id,timezone,is_organizer,organizer_profile_complete']), $created];
            });
        } catch (Throwable $exception) {
            if ($newFiles !== []) {
                Storage::disk('uploads')->delete($newFiles);
            }

            throw $exception;
        }

        $oldFiles = array_values(array_diff(array_unique($oldFiles), $newFiles));

        if ($oldFiles !== []) {
            Storage::disk('uploads')->delete($oldFiles);
        }

        return [
            'organizer' => $organizer,
            'created' => $created,
        ];
    }
}
