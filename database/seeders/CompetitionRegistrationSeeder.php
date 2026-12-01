<?php

namespace Database\Seeders;

use App\Models\Competition\Competition;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Models\Registration\RegistrationStatusHistory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CompetitionRegistrationSeeder extends Seeder
{
    private const COMPETITION_ID = 15;

    private const PLAYER_EMAIL_PATTERN = 'demo.player.%02d@cuearena.test';

    public function run(): void
    {
        $competition = Competition::query()->with('organizer')->find(self::COMPETITION_ID);

        if (!$competition) {
            $this->command?->warn('Competition 12 was not found; no demo registrations were created.');

            return;
        }

        $entryFee = (float) ($competition->entry_fee ?? 0);
        $currency = $entryFee > 0 ? $competition->currency : null;

        if ($entryFee > 0 && !$currency) {
            throw new RuntimeException('Competition 12 has an entry fee but no currency; registrations cannot be seeded.');
        }

        $organizerUserId = $competition->organizer?->user_id;

        DB::transaction(function () use ($competition, $entryFee, $currency, $organizerUserId): void {
            for ($number = 1; $number <= 4; $number++) {
                $email = sprintf(self::PLAYER_EMAIL_PATTERN, $number);
                $user = User::query()->where('email', $email)->first();

                if (!$user || !$user->player()->exists()) {
                    throw new RuntimeException("Seed player {$email} is missing; run PlayerSeeder first.");
                }

                $registration = CompetitionRegistration::query()
                    ->where('competition_id', $competition->getKey())
                    ->where('user_id', $user->getKey())
                    ->first();
                $previousStatus = $registration?->status;
                $wasApproved = $previousStatus === CompetitionRegistration::STATUS_APPROVED;

                if (!$registration) {
                    $registration = new CompetitionRegistration([
                        'competition_id' => $competition->getKey(),
                        'user_id' => $user->getKey(),
                    ]);
                }

                $registration->fill([
                    'status' => CompetitionRegistration::STATUS_APPROVED,
                    'entry_fee_amount' => $entryFee,
                    'currency' => $currency,
                    'approved_at' => $registration->approved_at ?? now(),
                    'reviewed_at' => $registration->reviewed_at ?? now(),
                    'reviewed_by' => $registration->reviewed_by ?? $organizerUserId,
                ]);
                $registration->save();

                if (!$wasApproved) {
                    RegistrationStatusHistory::query()->firstOrCreate(
                        [
                            'registration_id' => $registration->getKey(),
                            'from_status' => $previousStatus ?? CompetitionRegistration::STATUS_PENDING,
                            'to_status' => CompetitionRegistration::STATUS_APPROVED,
                            'changed_by' => $organizerUserId,
                        ],
                        ['created_at' => now()],
                    );

                    $player = Player::query()->where('user_id', $user->getKey())->firstOrFail();
                    $counter = $competition->type === 'league' ? 'leagues' : 'tournaments';
                    $player->increment($counter);
                }
            }
        });

        $this->command?->info('Seeded 31 approved registrations for competition 12.');
    }
}
