<?php

namespace App\Services\Competition;

use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\User;
use App\Support\CompetitionPlayerName;
use App\Support\PlaceholderEmail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PlaceholderPlayerProvisioningService
{
    /** @return array{user: User, player: Player} */
    public function create(string $name, Organizer $organizer): array
    {
        $name = CompetitionPlayerName::normalize($name);
        if ($name === null || $name === '' || mb_strlen($name) > 255) {
            throw ValidationException::withMessages([
                'player_names' => 'Each player name must contain 1 to 255 characters and no control characters.',
            ]);
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $email = 'placeholder-'.Str::uuid().'@'.PlaceholderEmail::DOMAIN;
            if ($this->emailIsReserved($email)) {
                continue;
            }

            try {
                return DB::transaction(function () use ($email, $name, $organizer): array {
                    $user = new User();
                    $user->forceFill([
                        'name' => $name,
                        'email' => $email,
                        'password' => null,
                        'type' => 'user',
                        'status' => 'ACTIVE',
                        'is_placeholder' => true,
                        'is_organizer' => false,
                        'player_profile_complete' => false,
                        'organizer_profile_complete' => false,
                        'email_verified_at' => null,
                        'verification_code' => null,
                        'verification_code_expires_at' => null,
                        'provider_name' => null,
                        'provider_id' => null,
                    ]);
                    $user->save();

                    $player = $user->player()->make();
                    $player->forceFill([
                        'full_name' => $name,
                        'country_id' => $organizer->country_id,
                        'is_placeholder' => true,
                        'admin_blocked' => false,
                    ]);
                    $player->save();

                    return ['user' => $user, 'player' => $player];
                });
            } catch (QueryException $exception) {
                if (! $this->isEmailUniqueViolation($exception)) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException('Unable to generate a unique placeholder email address.');
    }

    private function emailIsReserved(string $email): bool
    {
        return User::withTrashed()
            ->where(function ($query) use ($email): void {
                $query->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                    ->orWhereRaw('LOWER(temp_email) = ?', [mb_strtolower($email)]);
            })
            ->exists();
    }

    private function isEmailUniqueViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'users_active_email_unique')
            || str_contains($message, 'users_email_unique')
            || str_contains($message, 'users.email');
    }
}
