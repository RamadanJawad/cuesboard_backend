<?php

namespace Tests\Feature\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Matches\MatchScoringSubmission;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Regions\Country;
use App\Models\User;
use App\Events\MatchScoreUpdated;
use App\Services\Matches\CompetitionMatchWinnerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DisciplineScoringWorkflowTest extends TestCase
{
    private User $owner;
    private Competition $competition;
    private Player $player1;
    private Player $player2;
    private CompetitionMatch $match;

    protected function setUp(): void
    {
        parent::setUp();
        $country = Country::query()->create([
            'name' => 'Discipline Test Country', 'iso2' => 'DT', 'iso3' => 'DTC', 'is_active' => true,
        ]);
        $this->owner = User::factory()->create(['is_organizer' => true]);
        Organizer::query()->create([
            'user_id' => $this->owner->id, 'country_id' => $country->id,
            'name' => 'Discipline Test Organizer', 'email' => $this->owner->email,
            'phone' => '+10000000000', 'logo' => 'organizers/discipline-test.png', 'established_at' => 2020,
        ]);
        $this->player1 = $this->makePlayer('Discipline Player One');
        $this->player2 = $this->makePlayer('Discipline Player Two');
        $this->competition = Competition::query()->forceCreate([
            'organizer_id' => $this->owner->organizer->id, 'type' => 'tournament', 'name' => 'Discipline Cup',
            'status' => 'published', 'visibility' => 'public', 'format' => 'round_robin', 'game_type' => 'Pool', 'discipline' => '9-Ball',
            'win_condition_type' => 'best_of', 'best_of' => 3, 'break_format' => 'alterante_break',
            'is_match_generated' => true, 'process_status' => 'match_generated',
        ]);
        $this->match = $this->makeMatch(1);
    }

    public function test_straight_pool_uses_points_target_and_rejects_unmodeled_shot_events(): void
    {
        $this->competition->update([
            'discipline' => 'Straight Pool (14.1 Continuous)', 'win_condition_type' => 'race_to', 'race_to' => 30,
            'best_of' => null,
        ]);
        $this->start($this->match)->assertJsonPath('data.scoring_mode', 'point_based')
            ->assertJsonPath('data.maximum_units', 1);
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->postShot($unit)->assertUnprocessable();
        $this->score($unit, 29, 28)->assertOk();
        $this->complete($unit, $this->player1)->assertUnprocessable();
        $this->score($unit, 30, 28)->assertOk();
        $this->complete($unit, $this->player1)->assertOk()
            ->assertJsonPath('data.match.player_1_score', 30)
            ->assertJsonPath('data.match.player_2_score', 28)
            ->assertJsonPath('data.match.winner_id', $this->player1->id);
    }

    public function test_one_pocket_requires_configured_manual_points_to_finish_a_rack(): void
    {
        $this->competition->update(['discipline' => 'One Pocket', 'best_of' => 1, 'race_to' => null]);
        $this->start($this->match)->assertJsonPath('data.scoring_profile.unit_target', 8);
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->postShot($unit)->assertUnprocessable();
        $this->score($unit, 7, 4)->assertOk();
        $this->complete($unit, $this->player1)->assertUnprocessable();
        $this->score($unit, 8, 4)->assertOk();
        $this->complete($unit, $this->player1)->assertOk()->assertJsonPath('data.match.player_1_score', 1)
            ->assertJsonPath('data.match.status', 'completed')->assertJsonPath('data.match.winner_id', $this->player1->id);
    }

    public function test_bank_pool_full_rack_profile_changes_default_target_to_eight(): void
    {
        $this->competition->update([
            'discipline' => 'Bank Pool', 'scoring_options' => ['rack_variant' => 'full_15_ball'],
            'best_of' => 1, 'race_to' => null,
        ]);
        $this->start($this->match)->assertJsonPath('data.scoring_profile.rack_variant', 'full_15_ball')
            ->assertJsonPath('data.scoring_profile.unit_target', 8);
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->score($unit, 8, 4)->assertOk();
        $this->complete($unit, $this->player1)->assertOk()->assertJsonPath('data.match.player_1_score', 1)
            ->assertJsonPath('data.match.status', 'completed');
    }

    public function test_new_rack_and_frame_profiles_use_the_shared_completion_flow(): void
    {
        $cases = [
            ['7-Ball', 'Pool', 'rack', 'CueStandings 7-Ball Manual Result v1', false],
            ['Chinese 8-Ball (Heyball)', 'Pool', 'rack', 'WPA Rules of Heyball effective 2025-08-16', false],
            ['6-Red Snooker', 'Snooker', 'frame', null, true],
            ['10-Red Snooker', 'Snooker', 'frame', null, true],
            ['Shoot-Out Snooker', 'Snooker', 'frame', 'World Snooker Shoot Out Rules', true],
        ];
        foreach ($cases as $index => [$discipline, $gameType, $unitType, $ruleset, $enterPoints]) {
            $this->competition->update([
                'game_type' => $gameType, 'discipline' => $discipline, 'ruleset' => $ruleset,
                'best_of' => 1, 'race_to' => null,
            ]);
            $match = $this->makeMatch($index + 2);
            $this->start($match)->assertJsonPath('data.current_unit.unit_type', $unitType);
            $unit = $match->matchDetails()->firstOrFail();
            if ($enterPoints) $this->score($unit, 5, 3)->assertOk();
            $this->complete($unit, $this->player1)->assertOk()->assertJsonPath('data.match.player_1_score', 1)
                ->assertJsonPath('data.match.status', 'completed');
        }
    }

    public function test_competition_edit_requires_the_selected_seven_ball_ruleset_and_persists_scoring_options(): void
    {
        $this->actingAsApi($this->owner)->patchJson('/api/competitions/'.$this->competition->id, [
            'game_type' => 'Pool', 'discipline' => '7-Ball', 'ruleset' => 'World Pool Rules',
        ])->assertUnprocessable()->assertJsonFragment(['field' => 'ruleset']);

        $this->actingAsApi($this->owner)->patchJson('/api/competitions/'.$this->competition->id, [
            'game_type' => 'Pool', 'discipline' => 'Bank Pool', 'ruleset' => 'World Pool Rules',
            'scoring_options' => ['rack_variant' => 'full_15_ball', 'unit_target' => 8],
        ])->assertOk()->assertJsonPath('data.scoring_options.rack_variant', 'full_15_ball')
            ->assertJsonPath('data.scoring_options.unit_target', 8);
    }

    public function test_finish_type_column_is_nullable_and_legacy_style_rows_default_to_null(): void
    {
        $this->assertTrue(Schema::hasColumn('match_details', 'finish_type'));
        $column = collect(DB::select("PRAGMA table_info('match_details')"))->firstWhere('name', 'finish_type');
        $this->assertNotNull($column);
        $this->assertSame('varchar', strtolower($column->type));
        $this->assertSame(0, (int) $column->notnull);
        $this->assertNull($column->dflt_value);

        $this->start($this->match)->assertOk();
        $this->assertNull($this->match->matchDetails()->firstOrFail()->finish_type);
    }

    public function test_normal_rack_completion_without_finish_type_remains_valid_and_null(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();

        $this->complete($unit, $this->player1)->assertOk()
            ->assertJsonPath('data.completed_unit.finish_type', null)
            ->assertJsonPath('data.history.0.finish_type', null)
            ->assertJsonPath('data.match.player_1_score', 1);

        $this->assertNull($unit->fresh()->finish_type);
    }

    public function test_break_and_run_is_stored_and_exposed_without_an_extra_rack_score(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();

        $this->complete($unit, $this->player1, 'break_and_run')->assertOk()
            ->assertJsonPath('data.completed_unit.finish_type', 'break_and_run')
            ->assertJsonPath('data.history.0.finish_type', 'break_and_run')
            ->assertJsonPath('data.match.player_1_score', 1)
            ->assertJsonPath('data.match.player_2_score', 0);

        $this->assertSame('break_and_run', $unit->fresh()->finish_type);
    }

    public function test_runout_can_be_recorded_for_a_player_other_than_the_breaker(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->assertNotSame((int) $unit->breaker_player_id, (int) $this->player2->id);

        $this->complete($unit, $this->player2, 'runout')->assertOk()
            ->assertJsonPath('data.completed_unit.finish_type', 'runout')
            ->assertJsonPath('data.match.player_2_score', 1);
    }

    public function test_invalid_finish_type_is_rejected_by_the_completion_request(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();

        $this->complete($unit, $this->player1, 'ordinary_finish')->assertUnprocessable()
            ->assertJsonFragment(['field' => 'finish_type']);
        $this->assertSame('in_progress', $unit->fresh()->status);
    }

    public function test_break_and_run_is_rejected_when_the_winner_is_not_the_recorded_breaker(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();

        $this->complete($unit, $this->player2, 'break_and_run')->assertUnprocessable()
            ->assertJsonFragment(['field' => 'finish_type']);
        $this->assertSame('in_progress', $unit->fresh()->status);
        $this->assertNull($unit->fresh()->finish_type);
        $this->assertSame(0, (int) $this->match->fresh()->player_1_score);
        $this->assertSame(0, (int) $this->match->fresh()->player_2_score);
    }

    public function test_finish_type_is_rejected_for_snooker_frames(): void
    {
        $this->competition->update(['discipline' => '6-Red Snooker', 'game_type' => 'Snooker']);
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();

        $this->complete($unit, $this->player1, 'runout')->assertUnprocessable()
            ->assertJsonFragment(['field' => 'finish_type']);
        $this->assertSame('frame', $unit->fresh()->unit_type);
        $this->assertSame('in_progress', $unit->fresh()->status);
    }

    public function test_finish_type_is_available_for_pool_racks_with_manual_unit_points(): void
    {
        $this->competition->update(['discipline' => 'One Pocket', 'best_of' => 1]);
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->score($unit, 8, 4)->assertOk();

        $this->complete($unit, $this->player1, 'runout')->assertOk()
            ->assertJsonPath('data.completed_unit.finish_type', 'runout')
            ->assertJsonPath('data.match.status', 'completed');
    }

    public function test_winner_must_be_an_assigned_participant_and_is_required(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $outsider = $this->makePlayer('Unassigned Scoring Player');

        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/units/{$unit->id}/complete", [])
            ->assertUnprocessable()->assertJsonFragment(['field' => 'winner_id']);
        $this->complete($unit, $outsider)->assertUnprocessable()->assertJsonFragment(['field' => 'winner_id']);
        $this->assertSame('in_progress', $unit->fresh()->status);
    }

    public function test_match_owner_authorization_is_still_required_for_finish_type_recording(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $unauthorized = User::factory()->create(['is_organizer' => true]);
        Organizer::query()->create([
            'user_id' => $unauthorized->id, 'country_id' => Country::query()->firstOrFail()->id,
            'name' => 'Unauthorized Organizer', 'email' => $unauthorized->email,
            'phone' => '+10000000001', 'logo' => 'organizers/unauthorized.png', 'established_at' => 2020,
        ]);

        $this->actingAsApi($unauthorized)->postJson("/api/organizer/matches/{$this->match->id}/units/{$unit->id}/complete", [
            'winner_id' => $this->player1->id,
            'finish_type' => 'break_and_run',
        ])->assertForbidden();
        $this->assertSame('in_progress', $unit->fresh()->status);
        $this->assertNull($unit->fresh()->finish_type);
    }

    public function test_retrying_completed_rack_cannot_increment_the_score_twice(): void
    {
        $this->competition->update(['best_of' => 1]);
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->complete($unit, $this->player1, 'break_and_run')->assertOk();

        $this->complete($unit, $this->player1, 'break_and_run')->assertUnprocessable();
        $this->assertSame(1, (int) $this->match->fresh()->player_1_score);
        $this->assertSame(1, $this->match->matchDetails()->where('status', 'completed')->count());
    }

    public function test_completion_rolls_back_finish_type_and_score_if_match_finalization_fails(): void
    {
        $this->competition->update(['best_of' => 1]);
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->mock(CompetitionMatchWinnerService::class, function ($mock): void {
            $mock->shouldReceive('finalizeWinnerWithinTransaction')
                ->once()->andThrow(new \RuntimeException('forced finalization failure'));
        });

        $this->withoutExceptionHandling();
        try {
            $this->complete($unit, $this->player1, 'break_and_run');
            $this->fail('The injected finalization failure should escape the request.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('forced finalization failure', $exception->getMessage());
        }

        $this->assertSame('in_progress', $unit->fresh()->status);
        $this->assertNull($unit->fresh()->winner_id);
        $this->assertNull($unit->fresh()->finish_type);
        $this->assertSame(0, (int) $this->match->fresh()->player_1_score);
        $this->assertSame(0, (int) $this->match->fresh()->score_revision);
    }

    public function test_public_match_details_and_shot_history_serialize_finish_type(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->postShot($unit)->assertCreated();
        $this->complete($unit, $this->player1, 'break_and_run')->assertOk();

        $this->getJson("/api/matches/{$this->match->id}/details")
            ->assertOk()->assertJsonPath('data.unit_history.0.finish_type', 'break_and_run');
        $this->getJson("/api/matches/{$this->match->id}/game-log")
            ->assertOk()->assertJsonPath('data.data.0.unit.finish_type', 'break_and_run');
    }

    public function test_live_score_broadcast_contract_remains_match_level(): void
    {
        Event::fake([MatchScoreUpdated::class]);
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->complete($unit, $this->player1, 'break_and_run')->assertOk();

        Event::assertDispatched(MatchScoreUpdated::class);
        $event = new MatchScoreUpdated($this->match->fresh(), true, true);
        $this->assertSame([
            'event_version', 'competition_id', 'match_id', 'score_revision', 'score', 'updated_at',
        ], array_keys($event->broadcastWith()));
    }

    public function test_individual_score_draft_plus_and_minus_actions_are_revision_safe_and_idempotent(): void
    {
        $this->start($this->match)->assertOk();
        $plus = [
            'expected_score_revision' => 0,
            'idempotency_key' => 'click-plus-1',
            'adjustments' => [['player_id' => $this->player1->id, 'action' => 'plus']],
        ];

        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/score-draft", $plus)
            ->assertOk()->assertJsonPath('data.score.player_1', 1)
            ->assertJsonPath('data.score_revision', 1)->assertJsonPath('data.idempotent_replay', false);
        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/score-draft", $plus)
            ->assertOk()->assertJsonPath('data.score.player_1', 1)
            ->assertJsonPath('data.idempotent_replay', true);

        $minus = [
            'expected_score_revision' => 1,
            'idempotency_key' => 'click-minus-1',
            'adjustments' => [['player_id' => $this->player1->id, 'action' => 'minus']],
        ];
        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/score-draft", $minus)
            ->assertOk()->assertJsonPath('data.score.player_1', 0)
            ->assertJsonPath('data.score_revision', 2);

        $this->assertSame(0, (int) $this->match->fresh()->player_1_score);
        $this->assertSame(0, $this->match->matchDetails()->where('status', 'completed')->count());
        $this->assertSame('in_progress', $this->match->matchDetails()->firstOrFail()->status);
    }

    public function test_score_draft_plus_persists_the_selected_completed_rack_and_authoritative_state(): void
    {
        $this->start($this->match)->assertOk();
        $this->submitScoreDraft($this->match, $this->player1, 'plus', 0, 'rack-plus-player-one')
            ->assertOk()
            ->assertJsonPath('data.score.player_1', 1)
            ->assertJsonPath('data.score.player_2', 0)
            ->assertJsonPath('data.score_revision', 1);

        $unit = $this->match->matchDetails()->where('unit_number', 1)->firstOrFail();
        $this->assertSame((int) $this->match->id, (int) $unit->match_id);
        $this->assertSame('rack', $unit->unit_type);
        $this->assertSame((int) $this->player1->id, (int) $unit->winner_id);
        $this->assertSame('completed', $unit->status);
        $this->assertNotNull($unit->finished_at);
        $this->assertNull($unit->finish_type);

        $this->actingAsApi($this->owner)->getJson("/api/organizer/matches/{$this->match->id}/scoring")
            ->assertOk()
            ->assertJsonPath('data.match.player_1_score', 1)
            ->assertJsonPath('data.match.score_revision', 1)
            ->assertJsonPath('data.current_unit', null)
            ->assertJsonPath('data.history.0.id', $unit->id)
            ->assertJsonPath('data.history.0.winner_id', $this->player1->id)
            ->assertJsonPath('data.history.0.status', 'completed')
            ->assertJsonPath('data.history.0.finish_type', null);

        $this->getJson("/api/matches/{$this->match->id}/details")
            ->assertOk()
            ->assertJsonPath('data.score.player_1', 1)
            ->assertJsonPath('data.unit_history.0.winner_id', $this->player1->id)
            ->assertJsonPath('data.unit_history.0.status', 'completed');

        $playerTwoMatch = $this->makeMatch(2);
        $this->start($playerTwoMatch)->assertOk();
        $this->submitScoreDraft($playerTwoMatch, $this->player2, 'plus', 0, 'rack-plus-player-two')
            ->assertOk()->assertJsonPath('data.score.player_2', 1);
        $playerTwoUnit = $playerTwoMatch->matchDetails()->firstOrFail();
        $this->assertSame((int) $this->player2->id, (int) $playerTwoUnit->winner_id);
        $this->assertSame('completed', $playerTwoUnit->status);
        $this->assertNotNull($playerTwoUnit->finished_at);
    }

    public function test_two_plus_actions_complete_two_distinct_racks_and_keep_score_equal_to_history(): void
    {
        $this->competition->update(['best_of' => 7]);
        $this->start($this->match)->assertOk();
        $this->submitScoreDraft($this->match, $this->player1, 'plus', 0, 'two-racks-first')
            ->assertOk()->assertJsonPath('data.score_revision', 1);
        $this->submitScoreDraft($this->match, $this->player2, 'plus', 1, 'two-racks-second')
            ->assertOk()->assertJsonPath('data.score_revision', 2)
            ->assertJsonPath('data.score.player_1', 1)->assertJsonPath('data.score.player_2', 1);

        $units = $this->match->matchDetails()->orderBy('unit_number')->get();
        $this->assertCount(2, $units);
        $this->assertSame([1, 2], $units->pluck('unit_number')->all());
        $this->assertSame([$this->player1->id, $this->player2->id], $units->pluck('winner_id')->all());
        $this->assertSame(['completed', 'completed'], $units->pluck('status')->all());
        $this->assertSame(2, $this->match->matchDetails()->where('status', 'completed')->whereNull('voided_at')->count());

        $this->actingAsApi($this->owner)->getJson("/api/organizer/matches/{$this->match->id}/scoring")
            ->assertOk()->assertJsonPath('data.history.0.winner_id', $this->player1->id)
            ->assertJsonPath('data.history.1.winner_id', $this->player2->id)
            ->assertJsonPath('data.completed_units_count', 2)
            ->assertJsonPath('data.current_unit', null);
    }

    public function test_shared_finish_completion_records_break_and_run_once_and_replays_by_capability(): void
    {
        Event::fake([MatchScoreUpdated::class]);
        $this->competition->update(['best_of' => 3]);
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $access = $this->actingAsApi($this->owner)
            ->postJson("/api/organizer/matches/{$this->match->id}/scoring-access", [])
            ->assertCreated();
        $token = substr((string) $access->json('data.url'), (int) strrpos((string) $access->json('data.url'), '#') + 1);

        $this->withHeader('Authorization', 'Scoring '.$token)->getJson('/api/shared-scoring')
            ->assertOk()->assertJsonPath('data.current_unit.id', $unit->id)
            ->assertJsonPath('data.current_breaker_player_id', $this->player1->id)
            ->assertJsonPath('data.competition.scoring_profile.mode', 'rack_based');

        $payload = [
            'expected_score_revision' => 0,
            'idempotency_key' => 'shared-break-and-run',
            'winner_id' => $this->player1->id,
            'finish_type' => 'break_and_run',
        ];
        $send = fn () => $this->withHeader('Authorization', 'Scoring '.$token)
            ->postJson('/api/shared-scoring/complete', $payload);

        $send()->assertOk()->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.score.player_1', 1)->assertJsonPath('data.score.player_2', 0)
            ->assertJsonPath('data.score_revision', 1)->assertJsonPath('data.idempotent_replay', false)
            ->assertJsonPath('data.completed_unit.finish_type', 'break_and_run')
            ->assertJsonPath('data.completed_unit.winner_id', $this->player1->id)
            ->assertJsonPath('data.current_unit.unit_number', 2)
            ->assertJsonPath('data.current_unit.breaker_player_id', $this->player2->id);

        $this->assertSame('completed', $unit->fresh()->status);
        $this->assertSame('break_and_run', $unit->fresh()->finish_type);
        $this->assertSame(2, $this->match->matchDetails()->count());
        $send()->assertOk()->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.score.player_1', 1)->assertJsonPath('data.score_revision', 1);
        $this->assertSame(2, $this->match->matchDetails()->count());
        Event::assertDispatchedTimes(MatchScoreUpdated::class, 1);

        $audit = MatchScoringSubmission::query()->where('idempotency_key', 'shared-break-and-run')->firstOrFail();
        $this->assertSame('shared_finish_completion', $audit->action_type);
        $this->assertSame((int) $unit->id, (int) $audit->adjustments[0]['match_detail_id']);
    }

    public function test_shared_runout_can_award_the_non_breaker_but_break_and_run_cannot(): void
    {
        $this->competition->update(['best_of' => 3]);
        $this->start($this->match)->assertOk();
        $access = $this->actingAsApi($this->owner)
            ->postJson("/api/organizer/matches/{$this->match->id}/scoring-access", [])
            ->assertCreated();
        $token = substr((string) $access->json('data.url'), (int) strrpos((string) $access->json('data.url'), '#') + 1);

        $this->withHeader('Authorization', 'Scoring '.$token)->postJson('/api/shared-scoring/complete', [
            'expected_score_revision' => 0, 'idempotency_key' => 'wrong-breaker',
            'winner_id' => $this->player2->id, 'finish_type' => 'break_and_run',
        ])->assertUnprocessable()->assertJsonFragment(['field' => 'finish_type']);

        $this->withHeader('Authorization', 'Scoring '.$token)->postJson('/api/shared-scoring/complete', [
            'expected_score_revision' => 0, 'idempotency_key' => 'shared-runout',
            'winner_id' => $this->player2->id, 'finish_type' => 'runout',
        ])->assertOk()->assertJsonPath('data.score.player_1', 0)
            ->assertJsonPath('data.score.player_2', 1)
            ->assertJsonPath('data.completed_unit.finish_type', 'runout')
            ->assertJsonPath('data.completed_unit.winner_id', $this->player2->id);

        $this->assertSame(1, (int) $this->match->fresh()->player_2_score);
        $this->assertSame('runout', $this->match->matchDetails()->where('unit_number', 1)->value('finish_type'));
    }

    public function test_shared_finish_can_start_the_next_rack_using_the_breaker_from_history(): void
    {
        $this->competition->update(['best_of' => 5]);
        $this->start($this->match)->assertOk();
        $access = $this->actingAsApi($this->owner)
            ->postJson("/api/organizer/matches/{$this->match->id}/scoring-access", [])
            ->assertCreated();
        $token = substr((string) $access->json('data.url'), (int) strrpos((string) $access->json('data.url'), '#') + 1);
        $this->submitSharedScore($token, $this->player1, 'plus', 0, 'shared-before-finish')->assertOk();

        $this->withHeader('Authorization', 'Scoring '.$token)->getJson('/api/shared-scoring')
            ->assertOk()->assertJsonPath('data.current_unit', null)
            ->assertJsonPath('data.current_unit_number', 2)
            ->assertJsonPath('data.current_breaker_player_id', null)
            ->assertJsonPath('data.next_breaker_player_id', $this->player2->id);

        $this->withHeader('Authorization', 'Scoring '.$token)->postJson('/api/shared-scoring/complete', [
            'expected_score_revision' => 1,
            'idempotency_key' => 'shared-next-rack-break-and-run',
            'winner_id' => $this->player2->id,
            'finish_type' => 'break_and_run',
        ])->assertOk()->assertJsonPath('data.score.player_1', 1)
            ->assertJsonPath('data.score.player_2', 1)
            ->assertJsonPath('data.completed_unit.unit_number', 2)
            ->assertJsonPath('data.completed_unit.breaker_player_id', $this->player2->id)
            ->assertJsonPath('data.completed_unit.finish_type', 'break_and_run')
            ->assertJsonPath('data.current_unit.unit_number', 3)
            ->assertJsonPath('data.current_unit.breaker_player_id', $this->player1->id);
    }

    public function test_shared_scoring_applies_interleaved_player_minus_with_the_same_correction_rules(): void
    {
        $this->competition->update(['best_of' => 9]);
        $this->start($this->match)->assertOk();
        $access = $this->actingAsApi($this->owner)
            ->postJson("/api/organizer/matches/{$this->match->id}/scoring-access", [])
            ->assertCreated();
        $token = substr((string) $access->json('data.url'), (int) strrpos((string) $access->json('data.url'), '#') + 1);

        foreach ([$this->player1, $this->player2, $this->player1, $this->player2, $this->player1] as $revision => $winner) {
            $this->submitSharedScore($token, $winner, 'plus', $revision, 'shared-sequence-'.$revision)->assertOk();
        }
        $this->submitSharedScore($token, $this->player1, 'minus', 5, 'shared-minus-last-a')
            ->assertOk()->assertJsonPath('data.score.player_1', 2)->assertJsonPath('data.score.player_2', 2);
        $this->submitSharedScore($token, $this->player1, 'minus', 6, 'shared-minus-interleaved-a')
            ->assertOk()->assertJsonPath('data.score.player_1', 1)->assertJsonPath('data.score.player_2', 2);

        $this->assertNotNull($this->match->matchDetails()->where('unit_number', 3)->value('voided_at'));
        $this->assertNull($this->match->matchDetails()->where('unit_number', 3)->value('winner_id'));
        $this->assertSame((int) $this->player2->id, (int) $this->match->matchDetails()->where('unit_number', 4)->value('winner_id'));
        $this->assertSame('in_progress', $this->match->matchDetails()->where('unit_number', 5)->value('status'));
    }

    public function test_shared_idempotent_retry_still_replays_after_plus_finishes_the_match(): void
    {
        $this->competition->update(['best_of' => 1]);
        $this->start($this->match)->assertOk();
        $access = $this->actingAsApi($this->owner)
            ->postJson("/api/organizer/matches/{$this->match->id}/scoring-access", [])
            ->assertCreated();
        $token = substr((string) $access->json('data.url'), (int) strrpos((string) $access->json('data.url'), '#') + 1);

        $this->submitSharedScore($token, $this->player1, 'plus', 0, 'shared-final-plus')
            ->assertOk()->assertJsonPath('data.status', 'completed');
        $this->submitSharedScore($token, $this->player1, 'plus', 0, 'shared-final-plus')
            ->assertOk()->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.score_revision', 1)
            ->assertJsonPath('data.score.player_1', 1);
        $this->getJson('/api/shared-scoring', ['Authorization' => 'Scoring '.$token])->assertStatus(410);
    }

    public function test_minus_removes_the_latest_win_for_that_player_across_interleaved_history_and_preserves_shots(): void
    {
        Event::fake([MatchScoreUpdated::class]);
        $this->competition->update(['best_of' => 9]);
        $this->start($this->match)->assertOk();

        $this->postShot($this->match->matchDetails()->firstOrFail())->assertCreated();
        $this->submitScoreDraft($this->match, $this->player1, 'plus', 0, 'interleaved-a1')->assertOk();
        $this->submitScoreDraft($this->match, $this->player2, 'plus', 1, 'interleaved-b1')->assertOk();
        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/units", [])->assertCreated();
        $rackThree = $this->match->matchDetails()->where('unit_number', 3)->firstOrFail();
        $this->postShot($rackThree)->assertCreated();
        $this->complete($rackThree, $this->player1, 'break_and_run')->assertOk();
        $this->submitScoreDraft($this->match, $this->player2, 'plus', 3, 'interleaved-b2')->assertOk();
        $this->submitScoreDraft($this->match, $this->player1, 'plus', 4, 'interleaved-a3')->assertOk();

        $this->submitScoreDraft($this->match, $this->player1, 'minus', 5, 'interleaved-minus-a3')
            ->assertOk()->assertJsonPath('data.score.player_1', 2)->assertJsonPath('data.score.player_2', 2);
        $rackFive = $this->match->matchDetails()->where('unit_number', 5)->firstOrFail();
        $this->assertSame('in_progress', $rackFive->status);
        $this->assertNull($rackFive->winner_id);
        $this->assertNull($rackFive->finish_type);

        $this->submitScoreDraft($this->match, $this->player1, 'minus', 5, 'interleaved-stale-minus')
            ->assertConflict();
        $this->submitScoreDraft($this->match, $this->player1, 'minus', 5, 'interleaved-minus-a3')
            ->assertOk()->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.score.player_1', 2)->assertJsonPath('data.score_revision', 6);

        $this->submitScoreDraft($this->match, $this->player1, 'minus', 6, 'interleaved-minus-a2')
            ->assertOk()->assertJsonPath('data.score.player_1', 1)->assertJsonPath('data.score.player_2', 2);
        $rackThree->refresh();
        $this->assertSame('completed', $rackThree->status);
        $this->assertNull($rackThree->winner_id);
        $this->assertNull($rackThree->finish_type);
        $this->assertNotNull($rackThree->voided_at);
        $this->assertSame(1, $rackThree->shots()->count());
        $correctionAudit = MatchScoringSubmission::query()->where('idempotency_key', 'interleaved-minus-a2')->firstOrFail();
        $this->assertSame('break_and_run', $correctionAudit->adjustments[0]['corrected_unit_previous_state']['finish_type']);
        $this->assertSame((int) $this->player2->id, (int) $this->match->matchDetails()->where('unit_number', 4)->value('winner_id'));

        $state = $this->actingAsApi($this->owner)->getJson("/api/organizer/matches/{$this->match->id}/scoring")
            ->assertOk()->assertJsonPath('data.match.player_1_score', 1)
            ->assertJsonPath('data.match.player_2_score', 2)
            ->assertJsonPath('data.match.score_revision', 7)
            ->assertJsonPath('data.current_unit.id', $rackFive->id)
            ->assertJsonPath('data.history.0.unit_number', 1)
            ->assertJsonPath('data.history.1.unit_number', 2)
            ->assertJsonPath('data.history.2.unit_number', 4);
        $historyIds = collect($state->json('data.history'))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertNotContains((int) $rackThree->id, $historyIds);

        $this->getJson("/api/matches/{$this->match->id}/details")
            ->assertOk()->assertJsonPath('data.score.player_1', 1)
            ->assertJsonPath('data.score.player_2', 2)
            ->assertJsonPath('data.statistics.completed_units_count', 3)
            ->assertJsonPath('data.statistics.player_1_units_won', 1)
            ->assertJsonPath('data.statistics.player_2_units_won', 2)
            ->assertJsonPath('data.unit_history.2.status', 'voided')
            ->assertJsonPath('data.unit_history.2.winner_id', null)
            ->assertJsonPath('data.unit_history.2.finish_type', null);
        $this->getJson("/api/matches/{$this->match->id}/game-log?unit_id={$rackThree->id}")
            ->assertOk()->assertJsonPath('data.data.0.unit.status', 'voided')
            ->assertJsonPath('data.data.0.unit.winner_id', null)
            ->assertJsonPath('data.data.0.unit.finish_type', null);

        $this->submitScoreDraft($this->match, $this->player1, 'minus', 7, 'interleaved-minus-a1')
            ->assertOk()->assertJsonPath('data.score.player_1', 0)->assertJsonPath('data.score.player_2', 2);
        Event::assertDispatched(MatchScoreUpdated::class, function (MatchScoreUpdated $event): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'match.score.updated'
                && $event->broadcastOn()[0]->name === 'competition.'.$this->competition->id.'.scores'
                && $payload['score_revision'] === 8
                && $payload['score'] === ['player_1' => 0, 'player_2' => 2];
        });
        $revisionBeforeZeroMinus = (int) $this->match->fresh()->score_revision;
        $this->submitScoreDraft($this->match, $this->player1, 'minus', $revisionBeforeZeroMinus, 'interleaved-minus-at-zero')
            ->assertUnprocessable();
        $this->assertSame($revisionBeforeZeroMinus, (int) $this->match->fresh()->score_revision);
        $this->assertSame(0, (int) $this->match->fresh()->player_1_score);
        $this->assertSame(2, (int) $this->match->fresh()->player_2_score);
    }

    public function test_minus_preserves_shots_and_clears_runout_classification(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->postShot($unit)->assertCreated();
        $this->complete($unit, $this->player2, 'runout')->assertOk();

        $this->submitScoreDraft($this->match, $this->player2, 'minus', 1, 'remove-runout-rack')
            ->assertOk()->assertJsonPath('data.score.player_2', 0);
        $unit->refresh();
        $this->assertSame('in_progress', $unit->status);
        $this->assertNull($unit->winner_id);
        $this->assertNull($unit->finish_type);
        $this->assertNull($unit->finished_at);
        $this->assertSame(1, $unit->shots()->count());
    }

    public function test_minus_after_match_completion_conflicts_without_reversing_winner_or_bracket_progression(): void
    {
        $this->competition->update(['format' => 'single_elimination', 'best_of' => 1]);
        $this->match->update([
            'round_type' => 'semi_final', 'winner_next_match_number' => 3,
            'winner_plays_against_winner_of_match_number' => 2,
        ]);
        $otherSemiPlayer1 = $this->makePlayer('Other semifinal one');
        $otherSemiPlayer2 = $this->makePlayer('Other semifinal two');
        $otherSemi = CompetitionMatch::query()->create([
            'competition_id' => $this->competition->id, 'match_number' => 2, 'round_number' => 1,
            'round_type' => 'semi_final', 'status' => 'ready',
            'player_1_id' => $otherSemiPlayer1->id,
            'player_2_id' => $otherSemiPlayer2->id,
            'is_player_2_bye' => false, 'winner_plays_against_winner_of_match_number' => 1,
            'winner_next_match_number' => 3, 'player_1_score' => 0, 'player_2_score' => 0,
        ]);

        $this->start($this->match)->assertOk();
        $this->submitScoreDraft($this->match, $this->player1, 'plus', 0, 'finalizing-plus')
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.winner_id', $this->player1->id);
        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$otherSemi->id}/start", [
            'breaker_player_id' => $otherSemi->player_1_id,
        ])->assertOk();
        $this->complete($otherSemi->matchDetails()->firstOrFail(), $otherSemiPlayer1)->assertOk();
        $final = $this->competition->matches()->where('match_number', 3)->firstOrFail();
        $this->assertSame('ready', $final->status);
        $this->assertContains((int) $this->player1->id, [(int) $final->player_1_id, (int) $final->player_2_id]);

        $this->submitScoreDraft($this->match, $this->player1, 'minus', 1, 'completed-match-minus')
            ->assertConflict()->assertJsonPath('message', 'This match is complete. Score corrections cannot reverse its recorded winner or competition progression.');
        $this->assertSame('completed', $this->match->fresh()->status);
        $this->assertSame((int) $this->player1->id, (int) $this->match->fresh()->winner_id);
        $this->assertSame('ready', $final->fresh()->status);
        $this->assertSame((int) $this->player1->id, (int) $final->fresh()->player_1_id);
        $this->assertSame(1, (int) $this->match->fresh()->player_1_score);
    }

    public function test_stale_independent_score_click_is_rejected_without_double_application(): void
    {
        $this->start($this->match)->assertOk();
        $firstClick = [
            'expected_score_revision' => 0,
            'idempotency_key' => 'rapid-plus-one',
            'adjustments' => [['player_id' => $this->player1->id, 'action' => 'plus']],
        ];
        $secondClick = [
            'expected_score_revision' => 0,
            'idempotency_key' => 'rapid-plus-two',
            'adjustments' => [['player_id' => $this->player2->id, 'action' => 'plus']],
        ];

        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/score-draft", $firstClick)->assertOk();
        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/score-draft", $secondClick)
            ->assertStatus(409);

        $this->assertSame(1, (int) $this->match->fresh()->player_1_score);
        $this->assertSame(0, (int) $this->match->fresh()->player_2_score);
        $this->assertSame(1, $this->match->matchDetails()->where('status', 'completed')->count());
    }

    public function test_match_level_score_completes_a_match_without_units_and_is_idempotent(): void
    {
        $this->competition->update(['format' => 'single_elimination']);
        $this->match->update(['round_type' => 'final']);
        $payload = [
            'player_1_score' => 5,
            'player_2_score' => 3,
            'expected_score_revision' => 0,
            'idempotency_key' => 'manual-final-score-one',
        ];

        $this->actingAsApi($this->owner)
            ->patchJson('/api/organizer/matches/'.$this->match->id.'/score', $payload)
            ->assertOk()
            ->assertJsonPath('data.match_id', $this->match->id)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.score.player_1', 5)
            ->assertJsonPath('data.score.player_2', 3)
            ->assertJsonPath('data.score_revision', 1)
            ->assertJsonPath('data.winner_id', $this->player1->id)
            ->assertJsonPath('data.idempotent_replay', false);

        $this->assertSame(0, $this->match->matchDetails()->count());
        $this->assertDatabaseHas('match_scoring_submissions', [
            'match_id' => $this->match->id,
            'actor_user_id' => $this->owner->id,
            'action_type' => 'organizer_match_score',
            'previous_player_1_score' => 0,
            'previous_player_2_score' => 0,
            'new_player_1_score' => 5,
            'new_player_2_score' => 3,
            'score_revision' => 1,
        ]);

        $this->actingAsApi($this->owner)
            ->patchJson('/api/organizer/matches/'.$this->match->id.'/score', $payload)
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true)
            ->assertJsonPath('data.score.player_1', 5);
        $this->assertSame(1, MatchScoringSubmission::query()->where('match_id', $this->match->id)->count());
    }

    public function test_match_level_score_updates_a_winner_only_match_without_reversing_its_winner(): void
    {
        $this->actingAsApi($this->owner)
            ->putJson('/api/organizer/matches/'.$this->match->id.'/winner', ['winner_id' => $this->player1->id])
            ->assertOk();

        $this->actingAsApi($this->owner)
            ->patchJson('/api/organizer/matches/'.$this->match->id.'/score', [
                'player_1_score' => 7,
                'player_2_score' => 4,
                'expected_score_revision' => 0,
                'idempotency_key' => 'winner-only-score',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.winner_id', $this->player1->id)
            ->assertJsonPath('data.score.player_1', 7)
            ->assertJsonPath('data.score.player_2', 4);

        $this->actingAsApi($this->owner)
            ->patchJson('/api/organizer/matches/'.$this->match->id.'/score', [
                'player_1_score' => 2,
                'player_2_score' => 8,
                'expected_score_revision' => 1,
                'idempotency_key' => 'winner-only-score-reversal',
            ])
            ->assertStatus(409);

        $this->assertSame((int) $this->player1->id, (int) $this->match->fresh()->winner_id);
        $this->assertSame([7, 4], [(int) $this->match->fresh()->player_1_score, (int) $this->match->fresh()->player_2_score]);
        $this->assertSame(0, $this->match->matchDetails()->count());
    }

    public function test_match_level_score_rejects_matches_with_unit_history(): void
    {
        $this->start($this->match)->assertOk();

        $this->actingAsApi($this->owner)
            ->patchJson('/api/organizer/matches/'.$this->match->id.'/score', [
                'player_1_score' => 3,
                'player_2_score' => 1,
                'expected_score_revision' => 0,
                'idempotency_key' => 'unit-history-score',
            ])
            ->assertStatus(409);

        $this->assertSame(0, (int) $this->match->fresh()->player_1_score);
        $this->assertSame(1, $this->match->matchDetails()->count());
    }

    public function test_minus_correction_clears_finish_type_while_reopening_the_latest_rack(): void
    {
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();
        $this->complete($unit, $this->player1, 'break_and_run')->assertOk();

        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/score-draft", [
            'expected_score_revision' => 1,
            'idempotency_key' => 'correct-finish-classification',
            'adjustments' => [['player_id' => $this->player1->id, 'action' => 'minus']],
        ])->assertOk()->assertJsonPath('data.score.player_1', 0);

        $this->assertSame('in_progress', $unit->fresh()->status);
        $this->assertNull($unit->fresh()->finish_type);
    }

    public function test_finish_type_cannot_be_submitted_through_score_adjustment_actions(): void
    {
        $this->start($this->match)->assertOk();
        $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$this->match->id}/score-draft", [
            'expected_score_revision' => 0,
            'idempotency_key' => 'not-a-finish-action',
            'adjustments' => [['player_id' => $this->player1->id, 'action' => 'plus']],
            'finish_type' => 'break_and_run',
        ])->assertUnprocessable()->assertJsonFragment(['field' => 'finish_type']);

        $this->assertSame(0, (int) $this->match->fresh()->player_1_score);
        $this->assertSame('in_progress', $this->match->matchDetails()->firstOrFail()->status);
    }

    public function test_league_match_scoring_still_completes_a_pool_rack(): void
    {
        $this->competition->update(['type' => 'league', 'best_of' => 3]);
        $this->start($this->match)->assertOk();
        $unit = $this->match->matchDetails()->firstOrFail();

        $this->complete($unit, $this->player1, 'runout')->assertOk()
            ->assertJsonPath('data.match.player_1_score', 1)
            ->assertJsonPath('data.match.status', 'in_progress')
            ->assertJsonPath('data.completed_unit.finish_type', 'runout');
    }

    private function start(CompetitionMatch $match)
    {
        return $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$match->id}/start", [
            'breaker_player_id' => $this->player1->id,
        ]);
    }

    private function score($unit, int $player1Points, int $player2Points)
    {
        return $this->actingAsApi($this->owner)->patchJson(
            "/api/organizer/matches/{$unit->match_id}/units/{$unit->id}/score",
            ['player_1_points' => $player1Points, 'player_2_points' => $player2Points],
        );
    }

    private function complete($unit, Player $winner, ?string $finishType = null)
    {
        $payload = ['winner_id' => $winner->id];
        if ($finishType !== null) $payload['finish_type'] = $finishType;

        return $this->actingAsApi($this->owner)->postJson(
            "/api/organizer/matches/{$unit->match_id}/units/{$unit->id}/complete",
            $payload,
        );
    }

    private function postShot($unit)
    {
        return $this->actingAsApi($this->owner)->postJson(
            "/api/organizer/matches/{$unit->match_id}/units/{$unit->id}/shots",
            [
                'idempotency_key' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
                'player_id' => $this->player1->id, 'shot_type' => 'pot_attempt',
                'shot_result' => 'success', 'ball_types' => ['3'],
            ],
        );
    }

    private function makeMatch(int $matchNumber): CompetitionMatch
    {
        return CompetitionMatch::query()->create([
            'competition_id' => $this->competition->id, 'match_number' => $matchNumber,
            'round_number' => 1, 'round_type' => 'regular_round', 'status' => 'ready',
            'player_1_id' => $this->player1->id, 'player_2_id' => $this->player2->id,
            'is_player_2_bye' => false, 'player_1_score' => 0, 'player_2_score' => 0,
        ]);
    }

    private function submitScoreDraft(CompetitionMatch $match, Player $player, string $action, int $revision, string $key)
    {
        return $this->actingAsApi($this->owner)->postJson("/api/organizer/matches/{$match->id}/score-draft", [
            'expected_score_revision' => $revision,
            'idempotency_key' => $key,
            'adjustments' => [['player_id' => $player->id, 'action' => $action]],
        ]);
    }

    private function submitSharedScore(string $token, Player $player, string $action, int $revision, string $key)
    {
        return $this->withHeader('Authorization', 'Scoring '.$token)->postJson('/api/shared-scoring/score', [
            'expected_score_revision' => $revision,
            'idempotency_key' => $key,
            'adjustments' => [['player_id' => $player->id, 'action' => $action]],
        ]);
    }

    private function makePlayer(string $name): Player
    {
        return Player::query()->forceCreate(['user_id' => User::factory()->create()->id, 'full_name' => $name]);
    }
}
