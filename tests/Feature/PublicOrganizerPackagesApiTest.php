<?php

namespace Tests\Feature;

use App\Models\SubscriptionPackage;
use Tests\TestCase;

class PublicOrganizerPackagesApiTest extends TestCase
{
    public function test_unauthenticated_visitors_can_list_active_packages_with_public_limits(): void
    {
        $package = $this->package([
            'name' => 'Venue Starter',
            'group_key' => 'club_venue',
            'description' => 'Customer-facing package copy.',
            'number_of_competitions' => 3,
            'max_players_per_competition' => 16,
            'allow_multiple_scoreboard_devices' => true,
        ]);

        $this->getJson('/api/organizer-packages')
            ->assertOk()
            ->assertJsonPath('success', 1)
            ->assertJsonPath('message', 'Organizer packages retrieved successfully')
            ->assertJsonPath('data.0.id', $package->id)
            ->assertJsonPath('data.0.group_label', 'For Clubs and Venues')
            ->assertJsonPath('data.0.description', 'Customer-facing package copy.')
            ->assertJsonPath('data.0.price', '19.99')
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('data.0.number_of_competitions', 3)
            ->assertJsonPath('data.0.max_players_per_competition', 16)
            ->assertJsonPath('data.0.allow_multiple_scoreboard_devices', true)
            ->assertJsonMissingPath('data.0.is_active')
            ->assertJsonMissingPath('data.0.subscriptions')
            ->assertJsonMissingPath('data.0.admin_audits');
    }

    public function test_public_list_hides_inactive_packages_and_orders_stably(): void
    {
        $first = $this->package([
            'group_key' => 'club_venue',
            'name' => 'First',
            'sort_order' => 1,
        ]);
        $secondSameOrder = $this->package([
            'group_key' => 'club_venue',
            'name' => 'Second at same order',
            'sort_order' => 1,
        ]);
        $later = $this->package([
            'group_key' => 'club_venue',
            'name' => 'Later',
            'sort_order' => 5,
        ]);
        $individual = $this->package([
            'group_key' => 'individual',
            'name' => 'Individual',
            'sort_order' => 0,
        ]);
        $this->package(['is_active' => false, 'name' => 'Hidden']);

        $this->getJson('/api/organizer-packages')
            ->assertOk()
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $secondSameOrder->id)
            ->assertJsonPath('data.2.id', $later->id)
            ->assertJsonPath('data.3.id', $individual->id)
            ->assertJsonMissing(['name' => 'Hidden']);
    }

    public function test_public_list_can_filter_by_configured_group(): void
    {
        $clubPackage = $this->package(['group_key' => 'club_venue']);
        $this->package(['group_key' => 'individual']);

        $this->getJson('/api/organizer-packages?group=club_venue')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $clubPackage->id)
            ->assertJsonPath('data.0.group_key', 'club_venue');
    }

    public function test_public_list_rejects_unknown_group_values(): void
    {
        $this->getJson('/api/organizer-packages?group=unknown')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'group');
    }

    public function test_public_list_returns_legacy_packages_with_null_limits(): void
    {
        $legacy = $this->package([
            'number_of_competitions' => null,
            'max_players_per_competition' => null,
        ]);

        $this->getJson('/api/organizer-packages')
            ->assertOk()
            ->assertJsonPath('data.0.id', $legacy->id)
            ->assertJsonPath('data.0.number_of_competitions', null)
            ->assertJsonPath('data.0.max_players_per_competition', null)
            ->assertJsonPath('data.0.allow_multiple_scoreboard_devices', false);
    }

    private function package(array $overrides = []): SubscriptionPackage
    {
        static $sequence = 0;
        $sequence++;

        return SubscriptionPackage::query()->create(array_merge([
            'group_key' => 'individual',
            'name' => 'Package '.$sequence,
            'description' => null,
            'price' => '19.99',
            'duration_unit' => 'months',
            'duration_value' => 1,
            'number_of_competitions' => 10,
            'max_players_per_competition' => 32,
            'is_trial' => false,
            'is_active' => true,
            'sort_order' => 0,
        ], $overrides));
    }
}
