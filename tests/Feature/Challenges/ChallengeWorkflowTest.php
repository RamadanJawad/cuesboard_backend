<?php

namespace Tests\Feature\Challenges;

use App\Events\ChallengeScoreUpdated;
use App\Events\ChallengeDeleted;
use App\Models\AdminRole;
use App\Models\Challenge;
use App\Models\ChallengeMatch;
use App\Models\ChallengeScoringAccess;
use App\Models\Player\Player;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ChallengeWorkflowTest extends TestCase
{
    private User $creator;
    private Player $player1;
    private User $opponent;
    private Player $player2;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->creator, $this->player1] = $this->makePlayer('Challenge Creator');
        [$this->opponent, $this->player2] = $this->makePlayer('Challenge Opponent');
    }

    public function test_create_is_authenticated_immediate_creator_owned_and_publicly_readable(): void
    {
        $this->postJson('/api/challenges', $this->createPayload())->assertUnauthorized();

        $createPayload = $this->createPayload();
        $this->actingAsApi($this->creator)->postJson('/api/challenges', $createPayload)
            ->assertCreated()->assertJsonPath('data.challenge.player_1_id', $this->player1->id)
            ->assertJsonPath('data.challenge.creator_user_id', $this->creator->id)
            ->assertJsonPath('data.challenge.challenge_statuses', 'in_progress')
            ->assertJsonPath('data.challenge.player_1_score', 0)
            ->assertJsonPath('data.challenge.player_2_score', 0)
            ->assertJsonPath('data.challenge.score_revision', 0)
            ->assertJsonPath('data.challenge.can_manage', true);

        $challenge = Challenge::query()->firstOrFail();
        $this->assertSame((int) $this->creator->id, (int) $challenge->creator_user_id);
        $this->assertSame('8-Ball (Eight Ball)', $challenge->discipline);
        $this->assertDatabaseHas('challenge_scoring_submissions', ['challenge_id' => $challenge->id, 'action_type' => 'create']);
        $this->assertDatabaseCount('competition_invitations', 0);
        $this->getJson('/api/challenges')->assertOk()->assertJsonPath('data.data.0.id', $challenge->id);
        $this->getJson('/api/challenges/'.$challenge->id)->assertOk()->assertJsonPath('data.challenge.id', $challenge->id);
        $this->getJson('/api/challenges/'.$challenge->id.'/score')->assertOk()->assertJsonPath('data.score.player_1', 0);
        $this->getJson('/api/challenges/'.$challenge->id.'/units')->assertOk()->assertJsonPath('data.units', []);

        $this->actingAsApi($this->creator)->postJson('/api/challenges', $createPayload)->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);
        $this->assertDatabaseCount('challenges', 1);
    }

    public function test_creator_can_delete_challenges_in_progress_completed_or_cancelled(): void
    {
        $inProgress = $this->createChallenge();
        $this->actingAsApi($this->creator)->deleteJson('/api/challenges/'.$inProgress->id)
            ->assertOk()->assertJsonPath('message', 'Challenge deleted successfully')->assertJsonPath('data', null);

        $completed = $this->createChallenge(['best_of' => 1]);
        $unit = $this->start($completed, $this->player1);
        $this->complete($completed, $unit, $this->player1, 1);
        $this->actingAsApi($this->creator)->deleteJson('/api/challenges/'.$completed->id)->assertOk();

        $cancelled = $this->createChallenge();
        $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$cancelled->id.'/cancel', [
            'expected_score_revision' => 0, 'idempotency_key' => $this->key(),
        ])->assertOk()->assertJsonPath('data.challenge.challenge_statuses', 'cancelled');
        $this->actingAsApi($this->creator)->deleteJson('/api/challenges/'.$cancelled->id)->assertOk();

        foreach ([$inProgress, $completed, $cancelled] as $challenge) {
            $deleted = Challenge::withTrashed()->findOrFail($challenge->id);
            $this->assertNotNull($deleted->deleted_at);
            $this->assertContains($deleted->challenge_statuses, ['in_progress', 'completed', 'cancelled']);
        }
    }

    public function test_only_creator_can_delete_and_admin_or_organizer_roles_do_not_bypass_ownership(): void
    {
        $challenge = $this->createChallenge();
        $unrelated = User::factory()->create();
        $admin = User::factory()->create(['type' => 'management']);
        $superAdmin = AdminRole::query()->create([
            'slug' => 'super-admin', 'name' => 'Super Admin', 'is_system' => true,
        ]);
        $admin->adminRoles()->attach($superAdmin->id);
        $organizer = User::factory()->create();
        $organizer->forceFill(['is_organizer' => true])->save();

        $this->app['auth']->forgetGuards();
        $this->deleteJson('/api/challenges/'.$challenge->id)->assertUnauthorized();
        $this->actingAsApi($this->opponent)->deleteJson('/api/challenges/'.$challenge->id)->assertForbidden();
        $this->actingAsApi($unrelated)->deleteJson('/api/challenges/'.$challenge->id)->assertForbidden();
        $this->actingAsApi($admin)->deleteJson('/api/challenges/'.$challenge->id)->assertForbidden();
        $this->actingAsApi($organizer)->deleteJson('/api/challenges/'.$challenge->id)->assertForbidden();
        $this->assertNull(Challenge::query()->findOrFail($challenge->id)->deleted_at);
    }

    public function test_delete_preserves_scoring_history_and_soft_deleted_challenge_is_hidden_from_normal_reads(): void
    {
        $challenge = $this->createChallenge();
        $unit = $this->start($challenge, $this->player1);
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/units/{$unit->id}/shots", [
            'player_id' => $this->player1->id, 'shot_type' => 'pot_attempt', 'shot_result' => 'success',
            'ball_types' => ['1'], 'expected_score_revision' => 1, 'idempotency_key' => $this->key(),
        ])->assertCreated();
        $unitId = $unit->id;
        $shotId = \App\Models\ChallengeShot::query()->value('id');
        $submissionIds = \App\Models\ChallengeScoringSubmission::query()->where('challenge_id', $challenge->id)->pluck('id')->all();

        $this->actingAsApi($this->creator)->deleteJson('/api/challenges/'.$challenge->id)->assertOk();

        $deleted = Challenge::withTrashed()->findOrFail($challenge->id);
        $this->assertNotNull($deleted->deleted_at);
        $this->assertSame('in_progress', $deleted->challenge_statuses);
        $this->assertSame($unitId, (int) $deleted->units()->firstOrFail()->id);
        $this->assertDatabaseHas('challenge_shots', ['id' => $shotId, 'challenge_match_id' => $unitId]);
        foreach ($submissionIds as $submissionId) {
            $this->assertDatabaseHas('challenge_scoring_submissions', ['id' => $submissionId, 'challenge_id' => $challenge->id]);
        }
        $this->assertCount(count($submissionIds), $deleted->submissions()->get());

        $this->getJson('/api/challenges')->assertOk()->assertJsonPath('data.total', 0);
        $this->actingAsApi($this->creator)->getJson('/api/me/challenges')->assertOk()->assertJsonPath('data.total', 0);
        $this->assertSame(0, $this->creator->challengesCreated()->count());
        $this->getJson('/api/challenges/'.$challenge->id)->assertNotFound();
        $this->getJson('/api/challenges/'.$challenge->id.'/score')->assertNotFound();
        $this->getJson('/api/challenges/'.$challenge->id.'/units')->assertNotFound();
        $this->actingAsApi($this->creator)->getJson('/api/challenges/'.$challenge->id.'/scoring')->assertNotFound();
    }

    public function test_deleted_challenge_rejects_later_scoring_and_duplicate_delete_has_no_second_event(): void
    {
        Event::fake();
        $challenge = $this->createChallenge();
        $shareUrl = $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/scoring-access', [])
            ->assertCreated()->json('data.url');
        $shareToken = parse_url($shareUrl, PHP_URL_FRAGMENT);
        $this->actingAsApi($this->creator)->deleteJson('/api/challenges/'.$challenge->id)->assertOk();
        Event::assertDispatchedTimes(ChallengeDeleted::class, 1);

        $this->actingAsApi($this->creator)->deleteJson('/api/challenges/'.$challenge->id)->assertNotFound();
        $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/units', [
            'breaker_player_id' => $this->player1->id, 'expected_score_revision' => 0, 'idempotency_key' => $this->key(),
        ])->assertNotFound();
        $this->getJson('/api/challenges/'.$challenge->id)->assertNotFound();
        $this->withHeader('Authorization', 'Scoring '.$shareToken)
            ->getJson('/api/shared-challenge-scoring/'.$challenge->id)->assertNotFound();
        $this->withHeader('Authorization', 'Scoring '.$shareToken)
            ->postJson('/api/shared-challenge-scoring/'.$challenge->id.'/units', [
                'breaker_player_id' => $this->player1->id, 'expected_score_revision' => 0, 'idempotency_key' => $this->key(),
            ])->assertNotFound();
        Event::assertDispatchedTimes(ChallengeDeleted::class, 1);

        $event = new ChallengeDeleted((int) $challenge->id);
        $this->assertSame('challenge.deleted', $event->broadcastAs());
        $this->assertSame('challenge.'.$challenge->id.'.scores', $event->broadcastOn()[0]->name);
        $this->assertSame([
            'event_version' => 1, 'challenge_id' => (int) $challenge->id, 'deleted' => true,
        ], $event->broadcastWith());
    }

    public function test_profiles_player_eligibility_target_and_multiple_challenges(): void
    {
        $this->actingAsApi($this->creator);
        $this->postJson('/api/challenges', $this->createPayload(['player_1_id' => $this->player2->id]))->assertUnprocessable();
        $odd = $this->createPayload(['best_of' => 2]);
        $this->postJson('/api/challenges', $odd)->assertUnprocessable();
        $this->postJson('/api/challenges', $this->createPayload(['discipline' => 'Straight Pool (14.1 Continuous)']))->assertUnprocessable();
        $this->postJson('/api/challenges', $this->createPayload(['discipline' => 'Shoot-Out Snooker']))->assertUnprocessable();
        $this->postJson('/api/challenges', $this->createPayload(['player_2_id' => $this->player1->id]))->assertUnprocessable();
        $this->player2->update(['admin_blocked' => true]);
        $this->postJson('/api/challenges', $this->createPayload())->assertUnprocessable();
        $this->player2->update(['admin_blocked' => false]);
        $this->opponent->update(['status' => 'SUSPENDED']);
        $this->postJson('/api/challenges', $this->createPayload())->assertUnprocessable();
        $this->opponent->update(['status' => 'ACTIVE']);

        $this->postJson('/api/challenges', $this->createPayload())->assertCreated();
        $this->postJson('/api/challenges', $this->createPayload(['win_condition_type' => 'race_to', 'race_to' => 2, 'best_of' => null]))->assertCreated();
        $this->assertDatabaseCount('challenges', 2);
        $this->actingAsApi($this->opponent)->getJson('/api/me/challenges')->assertOk()->assertJsonPath('data.total', 2);
    }

    public function test_user_without_player_profile_is_rejected(): void
    {
        $userWithoutProfile = User::factory()->create();
        $this->actingAsApi($userWithoutProfile)->postJson('/api/challenges', $this->createPayload())->assertUnprocessable();
    }

    public function test_every_rack_and_frame_catalog_profile_is_available_except_the_two_v1_exclusions(): void
    {
        $supportedNames = collect(config('disciplines'))
            ->filter(fn (array $row) => in_array((int) $row['id'], [1, 2, 3, 4, 5, 6, 8, 9, 10, 11, 12], true))
            ->pluck('name')->all();
        $this->actingAsApi($this->creator);
        foreach ($supportedNames as $name) {
            $this->postJson('/api/challenges', $this->createPayload(['discipline' => $name]))->assertCreated();
        }
        $this->assertDatabaseCount('challenges', count($supportedNames));
    }

    public function test_creator_only_pool_scoring_revisions_idempotency_and_best_of_completion(): void
    {
        $challenge = $this->createChallenge();
        $start = $this->postJson('/api/challenges/'.$challenge->id.'/units', [
            'breaker_player_id' => $this->player1->id, 'expected_score_revision' => 0, 'idempotency_key' => $this->key(),
        ])->assertCreated()->assertJsonPath('data.challenge.score_revision', 1);
        $unitId = $start->json('data.current_unit.id');
        $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/units', [
            'expected_score_revision' => 1, 'idempotency_key' => $this->key(),
        ])->assertUnprocessable();

        $this->actingAsApi($this->opponent)->patchJson("/api/challenges/{$challenge->id}/units/{$unitId}/score", [
            'player_1_points' => 1, 'player_2_points' => 0, 'expected_score_revision' => 1, 'idempotency_key' => $this->key(),
        ])->assertForbidden();
        $shotBody = [
            'player_id' => $this->player1->id, 'shot_type' => 'pot_attempt', 'shot_result' => 'success',
            'ball_types' => ['1', '2'], 'expected_score_revision' => 1, 'idempotency_key' => $this->key(),
        ];
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/units/{$unitId}/shots", $shotBody)
            ->assertCreated()->assertJsonPath('data.current_unit.shots.0.balls_potted', 2);
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/units/{$unitId}/shots", $shotBody)
            ->assertOk()->assertJsonPath('data.idempotent_replay', true);
        $this->assertSame(2, (int) Challenge::findOrFail($challenge->id)->score_revision);
        $scoreBody = ['player_1_points' => 0, 'player_2_points' => 0, 'expected_score_revision' => 1, 'idempotency_key' => $this->key()];
        $this->patchJson("/api/challenges/{$challenge->id}/units/{$unitId}/score", $scoreBody)->assertConflict();
        $this->postJson("/api/challenges/{$challenge->id}/units/{$unitId}/shots/undo", [
            'expected_score_revision' => 2, 'idempotency_key' => $this->key(),
        ])->assertOk()->assertJsonPath('data.challenge.score_revision', 3);
        $this->assertDatabaseCount('challenge_shots', 0);

        $completeBody = ['winner_id' => $this->player1->id, 'expected_score_revision' => 3, 'idempotency_key' => $this->key()];
        $this->postJson("/api/challenges/{$challenge->id}/units/{$unitId}/complete", $completeBody)
            ->assertOk()->assertJsonPath('data.challenge.player_1_score', 1)
            ->assertJsonPath('data.challenge.challenge_statuses', 'completed')
            ->assertJsonPath('data.challenge.winner_id', $this->player1->id);
        $this->postJson("/api/challenges/{$challenge->id}/units/{$unitId}/complete", $completeBody)
            ->assertOk()->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.challenge.player_1_score', 1);
        $this->postJson("/api/challenges/{$challenge->id}/units/{$unitId}/complete", [
            'winner_id' => $this->player1->id, 'expected_score_revision' => 4, 'idempotency_key' => $this->key(),
        ])->assertConflict();
        $this->postJson('/api/challenges/'.$challenge->id.'/cancel', [
            'expected_score_revision' => 4, 'idempotency_key' => $this->key(),
        ])->assertConflict();
        $this->assertDatabaseHas('challenges_matches', ['id' => $unitId, 'winner_id' => $this->player1->id, 'number_of_units_player_1' => 1]);
    }

    public function test_best_of_five_uses_three_as_the_winning_target(): void
    {
        $challenge = $this->createChallenge(['best_of' => 5]);
        $this->getJson('/api/challenges/'.$challenge->id)->assertOk()
            ->assertJsonPath('data.winning_target', 3)
            ->assertJsonPath('data.maximum_units', 5);
    }

    public function test_an_unrelated_user_cannot_read_scoring_workspace_or_cancel(): void
    {
        [$otherUser] = $this->makePlayer('Unrelated User');
        $challenge = $this->createChallenge();
        $this->actingAsApi($otherUser)->getJson('/api/challenges/'.$challenge->id.'/scoring')->assertForbidden();
        $this->actingAsApi($otherUser)->postJson('/api/challenges/'.$challenge->id.'/cancel', [
            'expected_score_revision' => 0, 'idempotency_key' => $this->key(),
        ])->assertForbidden();
    }

    public function test_first_breaker_must_be_one_of_the_challenge_participants(): void
    {
        [, $otherPlayer] = $this->makePlayer('Third Player');
        $challenge = $this->createChallenge();
        $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/units', [
            'breaker_player_id' => $otherPlayer->id, 'expected_score_revision' => 0, 'idempotency_key' => $this->key(),
        ])->assertUnprocessable();
        $this->assertSame(0, $challenge->units()->count());
    }

    public function test_idempotent_replay_does_not_increment_revision_and_key_payload_conflict_is_rejected(): void
    {
        $challenge = $this->createChallenge();
        $key = $this->key();
        $request = ['breaker_player_id' => $this->player1->id, 'expected_score_revision' => 0, 'idempotency_key' => $key];
        $this->postJson('/api/challenges/'.$challenge->id.'/units', $request)->assertCreated();
        $this->postJson('/api/challenges/'.$challenge->id.'/units', $request)->assertOk()->assertJsonPath('data.idempotent_replay', true);
        $this->assertSame(1, (int) $challenge->fresh()->score_revision);
        $request['breaker_player_id'] = $this->player2->id;
        $this->postJson('/api/challenges/'.$challenge->id.'/units', $request)->assertConflict();
    }

    public function test_alternate_break_and_race_to_completion_use_winning_target(): void
    {
        $challenge = $this->createChallenge(['win_condition_type' => 'race_to', 'race_to' => 2, 'best_of' => null]);
        $unit = $this->start($challenge, $this->player1);
        $this->complete($challenge, $unit, $this->player1, 1);
        $unit2 = $this->start($challenge, null, 2);
        $this->assertSame((int) $this->player2->id, (int) $unit2->breaker_player_id);
        $this->complete($challenge, $unit2, $this->player2, 3);
        $unit3 = $this->start($challenge, null, 4);
        $this->assertSame((int) $this->player1->id, (int) $unit3->breaker_player_id);
        $this->complete($challenge, $unit3, $this->player1, 5);
        $challenge->refresh();
        $this->assertSame('completed', $challenge->challenge_statuses);
        $this->assertSame((int) $this->player1->id, (int) $challenge->winner_id);
        $this->assertSame(2, (int) $challenge->player_1_score);
        $this->assertSame(1, (int) $challenge->player_2_score);
    }

    public function test_winner_break_uses_previous_unit_winner_as_next_breaker(): void
    {
        $challenge = $this->createChallenge(['win_condition_type' => 'race_to', 'race_to' => 2, 'best_of' => null, 'break_format' => 'winner_break']);
        $unit = $this->start($challenge, $this->player1);
        $this->complete($challenge, $unit, $this->player2, 1);
        $next = $this->start($challenge, null, 2);
        $this->assertSame((int) $this->player2->id, (int) $next->breaker_player_id);
    }

    public function test_snooker_foul_credits_opponent_and_undo_restores_frame_points(): void
    {
        $challenge = $this->createChallenge(['discipline' => 'Snooker']);
        $unit = $this->start($challenge, $this->player1);
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/units/{$unit->id}/shots", [
            'player_id' => $this->player1->id, 'shot_type' => 'escape', 'shot_result' => 'foul',
            'ball_types' => [], 'foul_points' => 4, 'expected_score_revision' => 1, 'idempotency_key' => $this->key(),
        ])->assertCreated()->assertJsonPath('data.current_unit.player_2_points', 4)
            ->assertJsonPath('data.current_unit.shots.0.points_awarded', 4);
        $this->postJson("/api/challenges/{$challenge->id}/units/{$unit->id}/shots/undo", [
            'expected_score_revision' => 2, 'idempotency_key' => $this->key(),
        ])->assertOk()->assertJsonPath('data.current_unit.player_2_points', 0);
        $this->actingAsApi($this->creator)->patchJson("/api/challenges/{$challenge->id}/units/{$unit->id}/score", [
            'player_1_points' => 52, 'player_2_points' => 20, 'expected_score_revision' => 3, 'idempotency_key' => $this->key(),
        ])->assertOk();
        $this->complete($challenge, $unit, $this->player1, 4);
        $this->assertSame('completed', $challenge->fresh()->challenge_statuses);
    }

    public function test_minus_correction_reopens_latest_unit_and_preserves_its_shots(): void
    {
        $challenge = $this->createChallenge(['best_of' => 3]);
        $unit1 = $this->start($challenge, $this->player1);
        $this->complete($challenge, $unit1, $this->player1, 1);
        $unit2 = $this->start($challenge, null, 2);
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/units/{$unit2->id}/shots", [
            'player_id' => $this->player2->id, 'shot_type' => 'pot_attempt', 'shot_result' => 'success',
            'ball_types' => ['9'], 'expected_score_revision' => 3, 'idempotency_key' => $this->key(),
        ])->assertCreated();
        $this->complete($challenge, $unit2, $this->player2, 4);
        $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/score-adjustments', [
            'adjustments' => [['player_id' => $this->player2->id, 'action' => 'minus']],
            'expected_score_revision' => 5, 'idempotency_key' => $this->key(),
        ])->assertOk()->assertJsonPath('data.challenge.player_1_score', 1)
            ->assertJsonPath('data.challenge.player_2_score', 0)
            ->assertJsonPath('data.operation.correction_status', 'reopened');
        $this->assertDatabaseHas('challenges_matches', [
            'id' => $unit2->id, 'status' => 'in_progress', 'winner_id' => null,
            'number_of_units_player_1' => 1, 'number_of_units_player_2' => 0,
        ]);
        $this->assertDatabaseCount('challenge_shots', 1);
        $this->getJson('/api/challenges/'.$challenge->id.'/units')->assertOk()
            ->assertJsonPath('data.units.1.shots.0.balls_potted', 1);
        $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/score-adjustments', [
            'adjustments' => [['player_id' => $this->player1->id, 'action' => 'plus']],
            'expected_score_revision' => 6, 'idempotency_key' => $this->key(),
        ])->assertOk()->assertJsonPath('data.challenge.player_1_score', 2)
            ->assertJsonPath('data.challenge.challenge_statuses', 'completed');
    }

    public function test_correction_of_an_earlier_win_voids_it_and_recalculates_later_unit_counters(): void
    {
        $challenge = $this->createChallenge(['best_of' => 5]);
        $first = $this->start($challenge, $this->player1);
        $this->complete($challenge, $first, $this->player1, 1);
        $second = $this->start($challenge, null, 2);
        $this->complete($challenge, $second, $this->player2, 3);
        $third = $this->start($challenge, null, 4);
        $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/score-adjustments', [
            'adjustments' => [['player_id' => $this->player1->id, 'action' => 'minus']],
            'expected_score_revision' => 5, 'idempotency_key' => $this->key(),
        ])->assertOk()->assertJsonPath('data.challenge.player_1_score', 0)
            ->assertJsonPath('data.challenge.player_2_score', 1)
            ->assertJsonPath('data.operation.correction_status', 'voided');
        $this->assertNotNull($first->fresh()->voided_at);
        $this->assertNull($first->fresh()->winner_id);
        $this->assertSame(0, (int) $second->fresh()->number_of_units_player_1);
        $this->assertSame(1, (int) $second->fresh()->number_of_units_player_2);
        $this->assertSame(0, (int) $third->fresh()->number_of_units_player_1);
        $this->assertSame(1, (int) $third->fresh()->number_of_units_player_2);
    }

    public function test_one_pocket_and_bank_pool_manual_targets_are_enforced(): void
    {
        foreach (['One Pocket' => [8, 7], 'Bank Pool' => [5, 4]] as $discipline => [$target, $short]) {
            $challenge = $this->createChallenge(['discipline' => $discipline, 'best_of' => 1]);
            $unit = $this->start($challenge, $this->player1);
            $this->actingAsApi($this->creator)->patchJson("/api/challenges/{$challenge->id}/units/{$unit->id}/score", [
                'player_1_points' => $short, 'player_2_points' => 1, 'expected_score_revision' => 1, 'idempotency_key' => $this->key(),
            ])->assertOk();
            $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/units/{$unit->id}/complete", [
                'winner_id' => $this->player1->id, 'expected_score_revision' => 2, 'idempotency_key' => $this->key(),
            ])->assertUnprocessable();
            $this->actingAsApi($this->creator)->patchJson("/api/challenges/{$challenge->id}/units/{$unit->id}/score", [
                'player_1_points' => $target, 'player_2_points' => 1, 'expected_score_revision' => 2, 'idempotency_key' => $this->key(),
            ])->assertOk();
            $this->complete($challenge, $unit, $this->player1, 3);
            $this->assertSame('completed', $challenge->fresh()->challenge_statuses);
        }
    }

    public function test_bank_pool_full_rack_options_reuse_existing_eight_point_target(): void
    {
        $response = $this->actingAsApi($this->creator)->postJson('/api/challenges', $this->createPayload([
            'discipline' => 'Bank Pool', 'scoring_options' => ['rack_variant' => 'full_15_ball'],
        ]))->assertCreated();
        $this->assertSame('full_15_ball', $response->json('data.challenge.scoring_profile.rack_variant'));
        $this->assertSame(8, $response->json('data.challenge.scoring_profile.unit_target'));
        $this->actingAsApi($this->creator)->postJson('/api/challenges', $this->createPayload([
            'discipline' => '9-Ball', 'scoring_options' => ['unit_target' => 8],
        ]))->assertUnprocessable();
    }

    public function test_creator_can_cancel_without_deleting_units_and_revisions_reject_stale_writes(): void
    {
        $challenge = $this->createChallenge();
        $unit = $this->start($challenge, $this->player1);
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/units/{$unit->id}/shots", [
            'player_id' => $this->player1->id, 'shot_type' => 'pot_attempt', 'shot_result' => 'success',
            'ball_types' => ['1'], 'expected_score_revision' => 1, 'idempotency_key' => $this->key(),
        ])->assertCreated();
        $this->actingAsApi($this->creator)->patchJson("/api/challenges/{$challenge->id}/units/{$unit->id}/score", [
            'player_1_points' => 12, 'player_2_points' => 9, 'expected_score_revision' => 0, 'idempotency_key' => $this->key(),
        ])->assertConflict();
        $this->actingAsApi($this->opponent)->postJson('/api/challenges/'.$challenge->id.'/cancel', [
            'expected_score_revision' => 2, 'idempotency_key' => $this->key(),
        ])->assertForbidden();
        $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/cancel', [
            'expected_score_revision' => 2, 'idempotency_key' => $this->key(),
        ])->assertOk()->assertJsonPath('data.challenge.challenge_statuses', 'cancelled');
        $this->assertDatabaseHas('challenges_matches', ['id' => $unit->id, 'status' => 'in_progress']);
        $this->assertDatabaseCount('challenge_shots', 1);
        $this->assertNotNull($challenge->fresh()->cancelled_at);
    }

    public function test_public_broadcast_contract_uses_a_dedicated_channel_and_payload(): void
    {
        Event::fake([ChallengeScoreUpdated::class]);
        $challenge = $this->createChallenge();
        Event::assertDispatched(ChallengeScoreUpdated::class);
        $this->start($challenge, $this->player1);
        Event::assertDispatchedTimes(ChallengeScoreUpdated::class, 2);
        $event = new ChallengeScoreUpdated($challenge->id);
        $this->assertSame('challenge.score.updated', $event->broadcastAs());
        $this->assertSame('challenge.'.$challenge->id.'.scores', $event->broadcastOn()[0]->name);
        $this->assertSame(1, $event->broadcastWith()['score_revision']);
        $this->assertArrayHasKey('challenge_statuses', $event->broadcastWith());
    }

    public function test_challenge_mutations_do_not_touch_player_official_stats_or_competitions(): void
    {
        $stats = [(int) $this->player1->fresh()->wins, (int) $this->player1->fresh()->loses, (int) $this->player1->fresh()->tournaments, (int) $this->player1->fresh()->leagues];
        $challenge = $this->createChallenge(['best_of' => 1]);
        $unit = $this->start($challenge, $this->player1);
        $this->complete($challenge, $unit, $this->player1, 1);
        $this->assertSame($stats, [$this->player1->fresh()->wins, $this->player1->fresh()->loses, $this->player1->fresh()->tournaments, $this->player1->fresh()->leagues]);
        $this->assertDatabaseCount('competitions', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_creator_can_issue_revoke_and_rotate_a_challenge_scoring_link(): void
    {
        $challenge = $this->createChallenge();
        // The fixture helper authenticates the creator to create this Challenge.
        // Clear that guard before asserting the access-management route is protected.
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/challenges/{$challenge->id}/scoring-access")->assertUnauthorized();
        $this->actingAsApi($this->opponent)->getJson("/api/challenges/{$challenge->id}/scoring-access")->assertForbidden();

        $this->actingAsApi($this->creator)->getJson("/api/challenges/{$challenge->id}/scoring-access")
            ->assertOk()->assertJsonPath('data.active', false)->assertJsonPath('data.raw_token_stored', false);
        $issued = $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/scoring-access", [])
            ->assertCreated()->assertJsonPath('data.active', true)->json('data.url');
        $token = parse_url($issued, PHP_URL_FRAGMENT);
        $access = ChallengeScoringAccess::query()->where('challenge_id', $challenge->id)->firstOrFail();
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
        $this->assertSame(hash('sha256', $token), $access->token_hash);
        $this->assertNotSame($token, $access->token_hash);

        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/scoring-access", [])->assertConflict();
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/scoring-access/revoke", [])
            ->assertOk()->assertJsonPath('data.active', false);
        $this->withHeader('Authorization', 'Scoring '.$token)->getJson("/api/shared-challenge-scoring/{$challenge->id}")->assertGone();

        $rotatedUrl = $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/scoring-access/regenerate", [])
            ->assertCreated()->assertJsonPath('data.active', true)->json('data.url');
        $rotatedToken = parse_url($rotatedUrl, PHP_URL_FRAGMENT);
        $this->assertNotSame($token, $rotatedToken);
        // Rotation replaces the only stored token hash, so the old bearer is unknown.
        $this->withHeader('Authorization', 'Scoring '.$token)->getJson("/api/shared-challenge-scoring/{$challenge->id}")->assertUnauthorized();
        $this->withHeader('Authorization', 'Scoring '.$rotatedToken)->getJson("/api/shared-challenge-scoring/{$challenge->id}")
            ->assertOk()->assertJsonPath('data.challenge.can_manage', false)->assertJsonPath('data.can_start_unit', true);
    }

    public function test_shared_challenge_scoring_uses_revisions_idempotency_and_expires_after_completion(): void
    {
        $challenge = $this->createChallenge(['best_of' => 1]);
        $url = $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/scoring-access", [])->assertCreated()->json('data.url');
        $token = parse_url($url, PHP_URL_FRAGMENT);
        $header = ['Authorization' => 'Scoring '.$token];
        $startPayload = ['breaker_player_id' => $this->player1->id, 'expected_score_revision' => 0, 'idempotency_key' => $this->key()];

        $start = $this->postJson("/api/shared-challenge-scoring/{$challenge->id}/units", $startPayload, $header)
            ->assertCreated()->assertJsonPath('data.challenge.can_manage', false)->assertJsonPath('data.challenge.score_revision', 1);
        $unitId = $start->json('data.current_unit.id');
        $this->postJson("/api/shared-challenge-scoring/{$challenge->id}/units", $startPayload, $header)
            ->assertOk()->assertJsonPath('data.idempotent_replay', true)->assertJsonPath('data.challenge.score_revision', 1);
        $this->assertDatabaseHas('challenge_scoring_submissions', [
            'challenge_id' => $challenge->id,
            'actor_user_id' => null,
            'scoring_access_id' => ChallengeScoringAccess::query()->where('challenge_id', $challenge->id)->value('id'),
            'idempotency_key' => $startPayload['idempotency_key'],
        ]);

        $this->postJson("/api/shared-challenge-scoring/{$challenge->id}/score-adjustments", [
            'adjustments' => [['player_id' => $this->player1->id, 'action' => 'plus']],
            'expected_score_revision' => 1, 'idempotency_key' => $this->key(),
        ], $header)->assertOk()->assertJsonPath('data.challenge.challenge_statuses', 'completed')
            ->assertJsonPath('data.challenge.player_1_score', 1);
        $this->assertSame('completed', $challenge->fresh()->challenge_statuses);
        $this->assertNotNull(ChallengeScoringAccess::query()->where('challenge_id', $challenge->id)->value('revoked_at'));
        $this->withHeader('Authorization', 'Scoring '.$token)->getJson("/api/shared-challenge-scoring/{$challenge->id}")->assertGone();
        $this->assertSame((int) $unitId, (int) $challenge->units()->firstOrFail()->id);
    }

    public function test_creator_cancellation_revokes_shared_challenge_scoring_and_link_cannot_cross_challenges(): void
    {
        $challenge = $this->createChallenge();
        $url = $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/scoring-access", [])->assertCreated()->json('data.url');
        $token = parse_url($url, PHP_URL_FRAGMENT);

        $otherChallenge = $this->createChallenge(['win_condition_type' => 'race_to', 'race_to' => 2, 'best_of' => null]);
        $header = ['Authorization' => 'Scoring '.$token];
        $this->getJson("/api/shared-challenge-scoring/{$otherChallenge->id}", $header)->assertGone();
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/cancel", [
            'expected_score_revision' => 0, 'idempotency_key' => $this->key(),
        ])->assertOk()->assertJsonPath('data.challenge.challenge_statuses', 'cancelled');
        $this->withHeader('Authorization', 'Scoring '.$token)->getJson("/api/shared-challenge-scoring/{$challenge->id}")->assertGone();
        $this->assertNotNull(ChallengeScoringAccess::query()->where('challenge_id', $challenge->id)->value('revoked_at'));
    }

    private function createChallenge(array $overrides = []): Challenge
    {
        $this->actingAsApi($this->creator)->postJson('/api/challenges', $this->createPayload($overrides))->assertSuccessful();
        return Challenge::query()->latest('id')->firstOrFail();
    }

    private function createPayload(array $overrides = []): array
    {
        return array_merge([
            'player_2_id' => $this->player2->id, 'discipline' => '8-Ball (Eight Ball)',
            'win_condition_type' => 'best_of', 'best_of' => 1, 'break_format' => 'alternate_break',
            'idempotency_key' => $this->key(),
        ], $overrides);
    }

    private function start(Challenge $challenge, ?Player $breaker, int $revision = 0): ChallengeMatch
    {
        $body = ['expected_score_revision' => $revision, 'idempotency_key' => $this->key()];
        if ($breaker) $body['breaker_player_id'] = $breaker->id;
        $response = $this->actingAsApi($this->creator)->postJson('/api/challenges/'.$challenge->id.'/units', $body)->assertCreated();
        return ChallengeMatch::findOrFail($response->json('data.current_unit.id'));
    }

    private function complete(Challenge $challenge, ChallengeMatch $unit, Player $winner, int $revision): void
    {
        $this->actingAsApi($this->creator)->postJson("/api/challenges/{$challenge->id}/units/{$unit->id}/complete", [
            'winner_id' => $winner->id, 'expected_score_revision' => $revision, 'idempotency_key' => $this->key(),
        ])->assertOk();
    }

    private function makePlayer(string $name): array
    {
        $user = User::factory()->create(['name' => $name]);
        $player = Player::query()->forceCreate(['user_id' => $user->id, 'full_name' => $name, 'admin_blocked' => false]);
        return [$user, $player];
    }

    private function key(): string { return (string) \Illuminate\Support\Str::uuid(); }
}
