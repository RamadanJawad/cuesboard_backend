<?php

namespace App\Services\Venue;

use App\Models\Organizer\Organizer;
use App\Models\User;
use App\Models\Venue\Venue;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class VenueService
{
    public function listForAuthenticatedOrganizer(User $user, array $filters): Collection
    {
        $organizer = $this->getOrganizer($user);
        $query = $organizer->venues()->with('country')->orderByDesc('created_at')->orderByDesc('id');

        foreach (['country_id', 'is_active', 'is_default'] as $filter) {
            if (!array_key_exists($filter, $filters)) {
                continue;
            }

            $value = in_array($filter, ['is_active', 'is_default'], true)
                ? filter_var($filters[$filter], FILTER_VALIDATE_BOOLEAN)
                : $filters[$filter];

            $query->where($filter, $value);
        }

        if (!empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($venues) use ($search): void {
                $venues->where('name', 'like', $search)
                    ->orWhere('city', 'like', $search)
                    ->orWhere('address', 'like', $search);
            });
        }

        return $query->get();
    }

    public function findForAuthenticatedOrganizer(User $user, int $venueId): Venue
    {
        return $this->getOrganizer($user)
            ->venues()
            ->with('country')
            ->findOrFail($venueId);
    }

    public function create(User $user, array $data): Venue
    {
        $newImage = null;

        try {
            return DB::transaction(function () use ($user, $data, &$newImage): Venue {
                $organizer = $this->lockOrganizer($user);
                $attributes = $this->storeImageIfUploaded($data, $newImage);

                if ($this->isDefault($attributes['is_default'] ?? false)) {
                    $this->clearDefaultVenues($organizer);
                }

                $venue = new Venue($attributes);
                $venue->organizer()->associate($organizer);
                $venue->save();

                return $venue->refresh()->load('country');
            }, 3);
        } catch (Throwable $exception) {
            $this->deleteFiles([$newImage]);
            throw $exception;
        }
    }

    public function update(User $user, int $venueId, array $data): Venue
    {
        $newImage = null;
        $oldImage = null;

        try {
            $venue = DB::transaction(function () use (
                $user,
                $venueId,
                $data,
                &$newImage,
                &$oldImage,
            ): Venue {
                $organizer = $this->lockOrganizer($user);
                $venue = $organizer->venues()->whereKey($venueId)->lockForUpdate()->firstOrFail();

                if (array_key_exists('image', $data)) {
                    $oldImage = $venue->getRawOriginal('image');
                }

                $attributes = $this->storeImageIfUploaded($data, $newImage);

                if (
                    array_key_exists('is_default', $attributes)
                    && $this->isDefault($attributes['is_default'])
                ) {
                    $this->clearDefaultVenues($organizer, $venue->getKey());
                }

                $venue->fill($attributes)->save();

                return $venue->refresh()->load('country');
            }, 3);
        } catch (Throwable $exception) {
            $this->deleteFiles([$newImage]);
            throw $exception;
        }

        if ($oldImage && $oldImage !== $newImage) {
            $this->deleteFiles([$oldImage]);
        }

        return $venue;
    }

    public function delete(User $user, int $venueId): void
    {
        DB::transaction(function () use ($user, $venueId): void {
            $organizer = $this->lockOrganizer($user);
            $venue = $organizer->venues()->whereKey($venueId)->lockForUpdate()->firstOrFail();
            $venue->delete();
        }, 3);
    }

    private function getOrganizer(User $user): Organizer
    {
        $organizer = $user->organizer()->first();

        if (!$user->is_organizer || !$organizer) {
            throw new AuthorizationException('An organizer profile is required to manage venues.');
        }

        return $organizer;
    }

    private function lockOrganizer(User $user): Organizer
    {
        $organizer = Organizer::query()
            ->where('user_id', $user->getKey())
            ->lockForUpdate()
            ->first();

        if (!$user->is_organizer || !$organizer) {
            throw new AuthorizationException('An organizer profile is required to manage venues.');
        }

        return $organizer;
    }

    private function clearDefaultVenues(Organizer $organizer, ?int $exceptVenueId = null): void
    {
        $query = $organizer->venues()->where('is_default', true);

        if ($exceptVenueId !== null) {
            $query->whereKeyNot($exceptVenueId);
        }

        $query->update([
            'is_default' => false,
            'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $data
     *  @return array<string, mixed>
     */
    private function storeImageIfUploaded(array $data, ?string &$newImage): array
    {
        if (($data['image'] ?? null) instanceof UploadedFile) {
            $newImage = $data['image']->store('venues', 'uploads');

            if (!$newImage) {
                throw new RuntimeException('Unable to store venue image.');
            }

            $data['image'] = $newImage;
        }

        return $data;
    }

    private function isDefault(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** @param array<int, string|null> $paths */
    private function deleteFiles(array $paths): void
    {
        $paths = array_values(array_filter($paths));

        if ($paths !== []) {
            Storage::disk('uploads')->delete($paths);
        }
    }
}
