<?php

namespace Tests\Feature\Player;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BilliardsRankingTest extends TestCase
{
    public function test_additive_migration_backfills_existing_players_without_changing_snooker_ranks(): void
    {
        $migration = require database_path('migrations/2026_11_02_000001_add_billiards_ranking_to_players_table.php');
        $migration->down();

        $player = User::factory()->create()->player()->create([
            'full_name' => 'Existing Player',
            'international_rank' => 12,
            'cue_rank' => 8,
        ]);

        $migration->up();

        $player->refresh();
        $this->assertTrue(Schema::hasColumn('players', 'billiards_ranking'));
        $this->assertSame('integer', Schema::getColumnType('players', 'billiards_ranking'));
        $column = collect(Schema::getColumns('players'))->firstWhere('name', 'billiards_ranking');
        $this->assertFalse($column['nullable']);
        $this->assertSame(0, (int) trim((string) $column['default'], "'\""));
        $this->assertSame(0, $player->billiards_ranking);
        $this->assertSame(12, $player->international_rank);
        $this->assertSame(8, $player->cue_rank);
    }

    public function test_new_players_default_to_integer_zero_and_player_apis_expose_the_value(): void
    {
        $player = User::factory()->create()->player()->create([
            'full_name' => 'New Player',
            'international_rank' => 12,
            'cue_rank' => 8,
        ]);

        $this->assertSame(0, $player->fresh()->billiards_ranking);
        $this->assertDatabaseHas('players', ['id' => $player->id, 'billiards_ranking' => 0]);

        $this->getJson('/api/players/'.$player->id)
            ->assertOk()
            ->assertJsonPath('data.international_rank', 12)
            ->assertJsonPath('data.cue_rank', 8)
            ->assertJsonPath('data.billiards_ranking', 0);

        $this->getJson('/api/players')
            ->assertOk()
            ->assertJsonPath('data.data.0.international_rank', 12)
            ->assertJsonPath('data.data.0.cue_rank', 8)
            ->assertJsonPath('data.data.0.billiards_ranking', 0);
    }

    public function test_profile_updates_cannot_set_ranking_and_omission_preserves_it(): void
    {
        $user = User::factory()->create();
        $player = $user->player()->create([
            'full_name' => 'Protected Player',
            'international_rank' => 12,
            'cue_rank' => 8,
            'billiards_ranking' => 21,
        ]);

        $this->actingAsApi($user)->putJson('/api/player-profile', [
            'city' => 'Cairo',
            'billiards_ranking' => 99,
        ])->assertOk()
            ->assertJsonPath('data.international_rank', 12)
            ->assertJsonPath('data.cue_rank', 8)
            ->assertJsonPath('data.billiards_ranking', 21);

        $this->assertDatabaseHas('players', [
            'id' => $player->id,
            'international_rank' => 12,
            'cue_rank' => 8,
            'billiards_ranking' => 21,
        ]);
    }

    public function test_home_popular_players_include_the_billiards_ranking_as_an_integer(): void
    {
        $player = User::factory()->create()->player()->create([
            'full_name' => 'Ranked Home Player',
            'international_rank' => 2,
            'cue_rank' => 8,
        ]);

        $response = $this->getJson('/api/home')->assertOk()
            ->assertJsonPath('data.popular_players.0.id', $player->id)
            ->assertJsonPath('data.popular_players.0.international_rank', 2)
            ->assertJsonPath('data.popular_players.0.cue_rank', 8)
            ->assertJsonPath('data.popular_players.0.billiards_ranking', 0);

        $this->assertSame(0, $response->json('data.popular_players.0.billiards_ranking'));
    }

    public function test_admin_can_update_billiards_ranking_without_changing_snooker_ranks(): void
    {
        $admin = User::factory()->create(['type' => 'admin']);
        $player = User::factory()->create()->player()->create([
            'full_name' => 'Admin Managed Player',
            'international_rank' => 12,
            'cue_rank' => 8,
            'billiards_ranking' => 21,
        ]);

        $this->actingAs($admin)->put(route('admin.players.update', $player), [
            'billiards_ranking' => 0,
        ])->assertRedirect();

        $player->refresh();
        $this->assertSame(0, $player->billiards_ranking);
        $this->assertSame(12, $player->international_rank);
        $this->assertSame(8, $player->cue_rank);

        $this->actingAs($admin)->get(route('admin.players.show', $player))
            ->assertOk()
            ->assertSee('Billiards rank');
        $this->actingAs($admin)->get(route('admin.players.edit', $player))
            ->assertOk()
            ->assertSee('name="billiards_ranking"', false);
    }

    public function test_admin_ranking_validation_rejects_negative_and_malformed_values(): void
    {
        $admin = User::factory()->create(['type' => 'admin']);
        $player = User::factory()->create()->player()->create(['billiards_ranking' => 15]);

        foreach ([-1, 'not-a-number'] as $value) {
            $this->actingAs($admin)->from(route('admin.players.edit', $player))->put(route('admin.players.update', $player), [
                'billiards_ranking' => $value,
            ])->assertSessionHasErrors('billiards_ranking');
        }

        $this->assertSame(15, $player->fresh()->billiards_ranking);
    }

    public function test_admin_player_creation_accepts_billiards_ranking(): void
    {
        $admin = User::factory()->create(['type' => 'admin']);
        $this->actingAs($admin)->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('name="player[billiards_ranking]"', false);

        $this->actingAs($admin)->post('/admin/users', [
            'profile_type' => 'player',
            'name' => 'Provisioned Player',
            'email' => 'billiards-player@example.test',
            'password' => 'Password12345',
            'password_confirmation' => 'Password12345',
            'email_verified' => true,
            'player' => [
                'international_rank' => 12,
                'cue_rank' => 8,
                'billiards_ranking' => 34,
            ],
        ])->assertRedirect();

        $player = User::query()->where('email', 'billiards-player@example.test')->firstOrFail()->player;
        $this->assertSame(34, $player->billiards_ranking);
        $this->assertSame(12, $player->international_rank);
        $this->assertSame(8, $player->cue_rank);

        $detail = $this->getJson('/api/players/'.$player->id)->assertOk();
        $this->assertSame(34, $detail->json('data.billiards_ranking'));
    }
}
