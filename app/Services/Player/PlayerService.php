<?php

namespace App\Services\Player;

use App\Models\Player\Player;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class PlayerService
{
    /** @param array<string, int|string> $filters */
    public function listPublicPlayers(array $filters)
    {
        $query = Player::query()
            ->select([
                'id', 'full_name', 'country_id', 'city', 'playing_status', 'bio',
                'website', 'facebook', 'instagram', 'youtube', 'image', 'cover',
                'tournaments', 'leagues', 'wins', 'loses', 'international_rank', 'cue_rank', 'billiards_ranking',
            ])
            ->with('country:id,name,iso2,flag_emoji')
            ->where('admin_blocked', false)
            ->where('is_placeholder', false)
            ->whereHas('user', fn ($user) => $user->where('status', 'ACTIVE')->where('is_placeholder', false));

        if (isset($filters['search']) && $filters['search'] !== '') {
            $query->whereRaw('LOWER(full_name) LIKE ?', ['%'.mb_strtolower($filters['search']).'%']);
        }

        foreach (['country_id', 'gender'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        foreach ([
            'international_rank_min' => ['international_rank', '>='],
            'international_rank_max' => ['international_rank', '<='],
            'cue_rank_min' => ['cue_rank', '>='],
            'cue_rank_max' => ['cue_rank', '<='],
        ] as $filter => [$column, $operator]) {
            if (isset($filters[$filter])) {
                $query->where($column, $operator, (int) $filters[$filter]);
            }
        }

        return $query->orderBy('full_name')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 12));
    }

    public function findPublicPlayer(int $playerId): Player
    {
        return Player::query()->where('admin_blocked', false)->where('is_placeholder', false)
            ->whereHas('user', fn ($user) => $user->where('status', 'ACTIVE')->where('is_placeholder', false))
            ->with([
            'country:id,name,iso2,iso3,flag_emoji',
            'user:id,name',
        ])->findOrFail($playerId);
    }

    /**
     * @return array{player: Player, created: bool}
     */
    public function upsertProfile(User $authenticatedUser, array $data): array
    {
        $newFiles = [];
        $oldFiles = [];

        try {
            [$player, $created] = DB::transaction(function () use ($authenticatedUser, $data, &$newFiles, &$oldFiles) {
                $user = User::query()
                    ->whereKey($authenticatedUser->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($user->is_placeholder) {
                    throw new AuthorizationException('Placeholder players cannot manage a Player profile.');
                }

                $player = Player::withTrashed()
                    ->where('user_id', $user->getKey())
                    ->lockForUpdate()
                    ->first();

                $created = $player === null;
                $player ??= $user->player()->make();
                $attributes = $data;
                foreach (['image', 'cover'] as $field) {
                    if (!array_key_exists($field, $data)) {
                        continue;
                    }

                    $existingPath = $player?->getRawOriginal($field);

                    if ($data[$field] instanceof UploadedFile) {
                        $player->setAttribute($field, $data[$field]);
                        $path = $player->getAttributes()[$field] ?? false;

                        if ($path === false) {
                            throw new RuntimeException("Unable to store player {$field}.");
                        }

                        $newFiles[] = $path;
                        $attributes[$field] = $path;

                        if ($existingPath) {
                            $oldFiles[] = $existingPath;
                        }
                    } elseif ($data[$field] === null) {
                        $attributes[$field] = null;

                        if ($existingPath) {
                            $oldFiles[] = $existingPath;
                        }
                    }
                }

                if ($player->exists && $player->trashed()) {
                    $player->restore();
                }

                $player->fill($attributes)->save();

                return [$player->refresh()->load('country'), $created];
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
            'player' => $player,
            'created' => $created,
        ];
    }
}
