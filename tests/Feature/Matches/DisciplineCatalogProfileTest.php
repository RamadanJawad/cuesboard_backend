<?php

namespace Tests\Feature\Matches;

use Tests\TestCase;

class DisciplineCatalogProfileTest extends TestCase
{
    public function test_catalog_preserves_legacy_ids_and_publishes_all_eight_scoring_profiles(): void
    {
        $response = $this->getJson('/api/disciplines')->assertOk();
        $rows = collect($response->json('data'))->keyBy('id');

        $this->assertSame(['8-Ball (Eight Ball)', '9-Ball', '10-Ball', 'Blackball', 'Snooker'],
            collect(range(1, 5))->map(fn ($id) => $rows[$id]['name'])->all());
        $this->assertSame([
            '7-Ball', 'Straight Pool (14.1 Continuous)', 'One Pocket', 'Bank Pool',
            'Chinese 8-Ball (Heyball)', '6-Red Snooker', '10-Red Snooker', 'Shoot-Out Snooker',
        ], collect(range(6, 13))->map(fn ($id) => $rows[$id]['name'])->all());
        $this->assertSame('point_based', $rows[7]['scoring_profile']['mode']);
        $this->assertSame('timed_frame', $rows[13]['scoring_profile']['mode']);
        $this->assertSame('CueStandings 7-Ball Manual Result v1', $rows[6]['scoring_profile']['ruleset']);
        $this->assertSame('short_9_ball', $rows[9]['scoring_profile']['rack_variant']);
        $this->assertSame(13, $rows->count());
        $this->assertCount(13, $rows->pluck('slug')->unique());
    }
}
