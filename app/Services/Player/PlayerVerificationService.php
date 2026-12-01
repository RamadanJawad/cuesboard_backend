<?php

namespace App\Services\Player;

use App\Models\Player\Player;
use App\Models\User;
use App\Services\Notifications\DatabaseNotificationService;
use Illuminate\Support\Facades\DB;

class PlayerVerificationService
{
    public function __construct(private readonly DatabaseNotificationService $notifications) {}

    public function verify(int $playerId, User $admin): Player
    {
        return DB::transaction(function () use ($playerId, $admin): Player {
            $player = Player::query()->lockForUpdate()->findOrFail($playerId);
            abort_if($player->is_placeholder || $player->user?->is_placeholder, 404);
            if ($player->verified_at === null) {
                $player->verified_at = now();
                $player->verified_by = $admin->getKey();
                $player->save();

                $recipient = $player->user;
                if ($recipient && $recipient->status === 'ACTIVE' && ! $player->admin_blocked
                    && (int) $recipient->getKey() !== (int) $admin->getKey()) {
                    $this->notifications->dispatchSimple(
                        [$recipient],
                        'player.verified',
                        'Player Profile Verified',
                        'Your Player profile has been verified.',
                        'تم توثيق ملف اللاعب',
                        'تم توثيق ملف اللاعب الخاص بك.',
                        'player',
                        $player->getKey(),
                        'player:'.$player->getKey().':verified:'.$player->verified_at?->format('U.u'),
                    );
                }
            }

            return $player->refresh();
        });
    }

    public function unverify(int $playerId, User $admin): Player
    {
        return DB::transaction(function () use ($playerId, $admin): Player {
            $player = Player::query()->lockForUpdate()->findOrFail($playerId);
            abort_if($player->is_placeholder || $player->user?->is_placeholder, 404);
            if ($player->verified_at !== null) {
                $player->unverified_at = now();
                $player->unverified_by = $admin->getKey();
                $player->verified_at = null;
                $player->verified_by = null;
                $player->save();

                $recipient = $player->user;
                if ($recipient && $recipient->status === 'ACTIVE'
                    && (int) $recipient->getKey() !== (int) $admin->getKey()) {
                    $this->notifications->dispatchSimple(
                        [$recipient],
                        'player.verification_removed',
                        'Player Verification Removed',
                        'Verification has been removed from your Player profile.',
                        'تمت إزالة توثيق اللاعب',
                        'تمت إزالة التوثيق من ملف اللاعب الخاص بك.',
                        'player',
                        $player->getKey(),
                        'player:'.$player->getKey().':verification-removed:'.$player->unverified_at?->format('U.u'),
                    );
                }
            }

            return $player->refresh();
        });
    }
}
