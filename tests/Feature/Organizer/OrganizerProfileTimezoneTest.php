<?php

namespace Tests\Feature\Organizer;

use App\Models\Organizer\Organizer;
use App\Models\Regions\Country;
use App\Models\User;
use Tests\TestCase;

class OrganizerProfileTimezoneTest extends TestCase
{
    public function test_profile_response_returns_saved_timezone_and_does_not_assign_a_missing_timezone(): void
    {
        [$owner] = $this->createOrganizerAccount('Timezone response');

        $this->actingAsApi($owner)
            ->getJson('/api/organizer-profile')
            ->assertOk()
            ->assertJsonStructure([
                'code', 'success', 'status', 'errors', 'message',
                'data' => [
                    'id', 'user_id', 'timezone', 'country_id', 'country', 'name', 'email',
                    'phone', 'logo', 'tournaments', 'leagues', 'established_at', 'venues_count',
                    'matches_count', 'join_requests_count',
                ],
            ])
            ->assertJsonPath('data.timezone', null);

        $this->assertNull($owner->fresh()->timezone);

        $owner->forceFill(['timezone' => 'Africa/Cairo'])->save();

        $this->actingAsApi($owner)
            ->getJson('/api/organizer-profile')
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Africa/Cairo')
            ->assertJsonPath('data.user_id', $owner->id);
    }

    public function test_profile_update_saves_timezone_and_preserves_existing_profile_fields(): void
    {
        [$owner] = $this->createOrganizerAccount('Timezone update');

        $this->actingAsApi($owner)
            ->putJson('/api/organizer-profile', ['name' => 'No timezone assigned'])
            ->assertOk()
            ->assertJsonPath('data.timezone', null);

        $this->assertNull($owner->fresh()->timezone);

        $this->actingAsApi($owner)
            ->putJson('/api/organizer-profile', [
                'timezone' => 'Asia/Muscat',
                'name' => 'Updated Organizer Name',
            ])
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Muscat')
            ->assertJsonPath('data.name', 'Updated Organizer Name');

        $this->assertSame('Asia/Muscat', $owner->fresh()->timezone);
        $this->assertSame('Updated Organizer Name', $owner->organizer->fresh()->name);

        $this->actingAsApi($owner)
            ->putJson('/api/organizer-profile', ['name' => 'Timezone Retained'])
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Muscat');

        $this->assertSame('Asia/Muscat', $owner->fresh()->timezone);
    }

    public function test_profile_update_accepts_valid_iana_timezones_and_allows_explicit_clear(): void
    {
        [$owner] = $this->createOrganizerAccount('Valid timezones');

        foreach (['Asia/Muscat', 'Asia/Riyadh', 'Africa/Cairo', 'Asia/Dubai'] as $timezone) {
            $this->actingAsApi($owner)
                ->putJson('/api/organizer-profile', ['timezone' => $timezone])
                ->assertOk()
                ->assertJsonPath('data.timezone', $timezone);
        }

        $this->actingAsApi($owner)
            ->putJson('/api/organizer-profile', ['timezone' => null])
            ->assertOk()
            ->assertJsonPath('data.timezone', null);

        $this->assertNull($owner->fresh()->timezone);
    }

    public function test_profile_update_rejects_invalid_timezone_without_changing_saved_value(): void
    {
        [$owner] = $this->createOrganizerAccount('Invalid timezone');
        $owner->forceFill(['timezone' => 'Asia/Riyadh'])->save();

        $response = $this->actingAsApi($owner)
            ->putJson('/api/organizer-profile', ['timezone' => 'Mars/Olympus'])
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'timezone']);

        $this->assertSame('Asia/Riyadh', $owner->fresh()->timezone);
    }

    public function test_profile_routes_require_authentication_and_timezone_update_is_scoped_to_caller(): void
    {
        $this->getJson('/api/organizer-profile')->assertUnauthorized();
        $this->putJson('/api/organizer-profile', ['timezone' => 'Asia/Muscat'])->assertUnauthorized();

        [$owner, $country] = $this->createOrganizerAccount('Caller timezone');
        [$otherUser] = $this->createOrganizerAccount('Other timezone', $country);
        $otherUser->forceFill(['timezone' => 'Africa/Cairo'])->save();

        $this->actingAsApi($owner)
            ->putJson('/api/organizer-profile', [
                'timezone' => 'Asia/Muscat',
                'user_id' => $otherUser->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Muscat')
            ->assertJsonPath('data.user_id', $owner->id);

        $this->assertSame('Asia/Muscat', $owner->fresh()->timezone);
        $this->assertSame('Africa/Cairo', $otherUser->fresh()->timezone);
    }

    /** @return array{User, Country} */
    private function createOrganizerAccount(string $name, ?Country $country = null): array
    {
        $country ??= Country::query()->create([
            'name' => $name.' Country '.uniqid(),
            'iso2' => strtoupper(fake()->unique()->lexify('??')),
            'iso3' => strtoupper(fake()->unique()->lexify('???')),
            'is_active' => true,
        ]);

        $owner = User::factory()->create(['is_organizer' => true]);
        Organizer::query()->create([
            'user_id' => $owner->id,
            'country_id' => $country->id,
            'name' => $name,
            'email' => $owner->email,
            'phone' => '+10000000000',
            'logo' => 'organizers/'.uniqid('timezone-test-').'.png',
            'established_at' => 2020,
        ]);

        return [$owner, $country];
    }
}
