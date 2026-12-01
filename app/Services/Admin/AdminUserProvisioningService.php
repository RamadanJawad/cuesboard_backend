<?php

namespace App\Services\Admin;

use App\Events\VerificationCodeRequested;
use App\Models\AdminAudit;
use App\Models\User;
use App\Support\PlaceholderEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AdminUserProvisioningService
{
    /** @return array{user: User} */
    public function create(array $data, User $admin): array
    {
        if (PlaceholderEmail::isReserved((string) ($data['email'] ?? ''))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'email' => 'This email namespace is reserved for placeholder players.',
            ]);
        }
        $storedFiles = [];
        $verified = (bool) ($data['email_verified'] ?? false);
        $verificationCode = $verified
            ? null
            : str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        try {
            $result = DB::transaction(function () use ($data, $admin, $verified, $verificationCode, &$storedFiles): array {
                $profileType = $data['profile_type'];
                $user = new User;
                $user->forceFill([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'type' => 'user',
                    'status' => 'ACTIVE',
                    'email_verified_at' => $verified ? now() : null,
                    'verification_code' => $verificationCode,
                    'verification_code_expires_at' => $verificationCode ? now()->addMinutes(10) : null,
                    'player_profile_complete' => false,
                    'organizer_profile_complete' => $profileType === 'organizer',
                    'is_organizer' => $profileType === 'organizer',
                ])->save();

                if ($profileType === 'player') {
                    $playerData = $data['player'] ?? [];
                    foreach (['image', 'cover'] as $field) {
                        $upload = data_get($playerData, $field);
                        if ($upload instanceof UploadedFile) {
                            $path = $upload->store('players', 'uploads');
                            if (! $path) throw new RuntimeException("Unable to store Player {$field}.");
                            $storedFiles[] = $path;
                            $playerData[$field] = $path;
                        }
                    }

                    $playerData['full_name'] = ($playerData['full_name'] ?? null) ?: $data['name'];
                    $player = $user->player()->create($playerData);
                    $this->audit($admin, 'player.created', $player, null, [
                        'user_id' => $user->id,
                        'full_name' => $player->full_name,
                    ]);
                } elseif ($profileType === 'organizer') {
                    $organizerData = $data['organizer'];
                    $upload = $organizerData['logo'];
                    $path = $upload->store('organizers', 'uploads');
                    if (! $path) throw new RuntimeException('Unable to store Organizer logo.');
                    $storedFiles[] = $path;
                    $organizerData['logo'] = $path;

                    $organizer = $user->organizer()->create($organizerData);
                    $this->audit($admin, 'organizer.created', $organizer, null, [
                        'user_id' => $user->id,
                        'name' => $organizer->name,
                        'country_id' => $organizer->country_id,
                    ]);
                }

                $this->audit($admin, 'user.created', $user, null, [
                    'name' => $user->name,
                    'email' => $user->email,
                    'type' => $user->type,
                    'profile_type' => $profileType,
                    'email_verified' => $verified,
                ]);

                return ['user' => $user->fresh()->load(['player', 'organizer'])];
            });
        } catch (Throwable $exception) {
            if ($storedFiles !== []) Storage::disk('uploads')->delete($storedFiles);
            throw $exception;
        }

        if ($verificationCode !== null) {
            event(new VerificationCodeRequested($result['user'], null, $verificationCode));
        }
        return $result;
    }

    private function audit(User $admin, string $action, object $target, ?array $before, ?array $after): void
    {
        AdminAudit::create([
            'actor_user_id' => $admin->id,
            'action' => $action,
            'target_type' => $target::class,
            'target_id' => $target->getKey(),
            'before_state' => $before,
            'after_state' => $after,
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 2000),
        ]);
    }
}
