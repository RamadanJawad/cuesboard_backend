<?php

namespace Database\Seeders;

use App\Models\Player\Player;
use App\Models\Regions\Country;
use App\Models\User;
use Illuminate\Database\Seeder;

class PlayerSeeder extends Seeder
{
    private const PLAYER_COUNT = 40;

    public function run(): void
    {
        $countryId = Country::query()->where('iso2', 'EG')->value('id');
        $cities = ['Cairo', 'Alexandria', 'Giza', 'Mansoura', 'Tanta'];
        $playingStatuses = ['pro', 'semi-pro', 'amateur'];

        for ($number = 31; $number <= self::PLAYER_COUNT; $number++) {
            $name = sprintf('Demo Player %02d', $number);
            $email = sprintf('demo.player.%02d@cuearena.test', $number);

            $user = User::query()->firstOrNew(['email' => $email]);
            $user->name = $name;
            $user->password = 'CueArenaDemo123!';
            $user->type = 'user';
            $user->status = 'ACTIVE';
            $user->email_verified_at ??= now();
            $user->player_profile_complete = true;
            $user->save();

            $player = Player::query()->firstOrNew(['user_id' => $user->getKey()]);
            $player->user_id = $user->getKey();
            $player->full_name = $name;
            $player->country_id = $countryId;
            $player->city = $cities[($number - 1) % count($cities)];
            $player->playing_status = $playingStatuses[($number - 1) % count($playingStatuses)];
            $player->international_rank = $number;
            $player->cue_rank = $number;
            $player->save();
        }
    }
}
