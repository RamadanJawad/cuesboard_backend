<?php

namespace Tests\Feature\Admin;

use App\Models\SubscriptionPackage;
use App\Models\AdminAudit;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SubscriptionPackagesAdminTest extends TestCase
{
    public function test_admin_can_view_the_package_catalog_and_sidebar_link(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $package = $this->package(['name' => 'Individual Trial', 'is_trial' => true, 'price' => '0.00', 'duration_value' => 7, 'duration_unit' => 'days']);

        $this->actingAs($admin)->get(route('admin.subscription-packages.index'))
            ->assertOk()->assertSee('Subscription Packages')->assertSee('Individual Trial')
            ->assertSee('Multiple scoreboard devices')->assertSee('Not allowed')
            ->assertSee('$0.00')->assertSee('7 days')
            ->assertSee(route('admin.subscription-packages.index'));
        $this->assertSame('Individual Trial', $package->name);
    }

    public function test_non_admin_users_cannot_access_package_management(): void
    {
        $this->get(route('admin.subscription-packages.index'))->assertRedirect(route('admin.login'));
        $user = User::factory()->create(['type' => 'user', 'status' => 'ACTIVE']);
        $this->actingAs($user)->get(route('admin.subscription-packages.index'))->assertForbidden();
        $this->post(route('admin.subscription-packages.store'), [])->assertForbidden();
    }

    public function test_admin_can_create_and_edit_a_package_with_usd_decimal_storage(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $payload = [
            'group_key' => 'individual',
            'name' => 'Individual Monthly',
            'description' => 'A configurable monthly package.',
            'price' => '9.99',
            'duration_unit' => 'months',
            'duration_value' => 1,
            'number_of_competitions' => 8,
            'max_players_per_competition' => 32,
            'allow_multiple_scoreboard_devices' => '1',
            'is_trial' => '0',
            'is_active' => '1',
            'sort_order' => 5,
        ];

        $this->actingAs($admin)->get(route('admin.subscription-packages.create'))
            ->assertOk()->assertSee('Price')->assertSee('USD')->assertSee('Number of Competitions')
            ->assertSee('Allow Multiple Scoreboard Devices')->assertSee('ربط أكثر من جهاز');
        $this->post(route('admin.subscription-packages.store'), $payload)
            ->assertRedirect(route('admin.subscription-packages.index'))->assertSessionHas('success');

        $package = SubscriptionPackage::query()->where('name', 'Individual Monthly')->firstOrFail();
        $this->assertSame('9.99', $package->price);
        $this->assertSame(1, $package->duration_value);
        $this->assertSame(8, $package->number_of_competitions);
        $this->assertSame(32, $package->max_players_per_competition);
        $this->assertTrue($package->fresh()->allow_multiple_scoreboard_devices);
        $this->assertIsBool($package->fresh()->allow_multiple_scoreboard_devices);
        $this->assertFalse($package->is_trial);
        $this->assertTrue($package->is_active);
        $this->assertDatabaseHas('admin_audits', ['action' => 'subscription_package.created', 'target_id' => $package->id]);
        $createdAudit = AdminAudit::query()->where('action', 'subscription_package.created')->latest('id')->firstOrFail();
        $this->assertSame(8, $createdAudit->after_state['number_of_competitions']);
        $this->assertSame(32, $createdAudit->after_state['max_players_per_competition']);
        $this->assertTrue($createdAudit->after_state['allow_multiple_scoreboard_devices']);

        $this->get(route('admin.subscription-packages.edit', $package))->assertOk()->assertSee('Individual Monthly');
        $payload['name'] = 'Individual Annual';
        $payload['duration_unit'] = 'years';
        $payload['price'] = '99.00';
        $payload['number_of_competitions'] = 20;
        $payload['max_players_per_competition'] = 64;
        $payload['allow_multiple_scoreboard_devices'] = '0';
        $this->put(route('admin.subscription-packages.update', $package), $payload)
            ->assertRedirect(route('admin.subscription-packages.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('subscription_packages', [
            'id' => $package->id, 'name' => 'Individual Annual', 'price' => '99.00', 'duration_unit' => 'years',
            'number_of_competitions' => 20, 'max_players_per_competition' => 64,
        ]);
        $this->assertDatabaseHas('admin_audits', ['action' => 'subscription_package.updated', 'target_id' => $package->id]);
        $updatedAudit = AdminAudit::query()->where('action', 'subscription_package.updated')->latest('id')->firstOrFail();
        $this->assertSame(8, $updatedAudit->before_state['number_of_competitions']);
        $this->assertSame(20, $updatedAudit->after_state['number_of_competitions']);
        $this->assertSame(32, $updatedAudit->before_state['max_players_per_competition']);
        $this->assertSame(64, $updatedAudit->after_state['max_players_per_competition']);
        $this->assertTrue($updatedAudit->before_state['allow_multiple_scoreboard_devices']);
        $this->assertFalse($updatedAudit->after_state['allow_multiple_scoreboard_devices']);
        $this->assertFalse($package->fresh()->allow_multiple_scoreboard_devices);
    }

    public function test_new_packages_default_to_disallowing_multiple_scoreboard_devices(): void
    {
        $package = $this->package()->fresh();

        $this->assertFalse($package->allow_multiple_scoreboard_devices);
        $this->assertIsBool($package->allow_multiple_scoreboard_devices);
    }

    public function test_group_name_duration_and_price_rules_are_validated(): void
    {
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $base = [
            'group_key' => 'individual', 'name' => 'New package', 'price' => '4.50',
            'duration_unit' => 'days', 'duration_value' => 7,
            'number_of_competitions' => 5, 'max_players_per_competition' => 16,
            'is_trial' => '0', 'is_active' => '1', 'sort_order' => 0,
        ];

        $this->actingAs($admin)->from(route('admin.subscription-packages.create'))->post(route('admin.subscription-packages.store'), [...$base, 'group_key' => 'unknown'])
            ->assertRedirect(route('admin.subscription-packages.create'))->assertSessionHasErrors('group_key');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'name' => ''])
            ->assertSessionHasErrors('name');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'price' => '-1.00'])
            ->assertSessionHasErrors('price');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'price' => '1.234'])
            ->assertSessionHasErrors('price');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'duration_unit' => 'weeks'])
            ->assertSessionHasErrors('duration_unit');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'duration_value' => 0])
            ->assertSessionHasErrors('duration_value');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'number_of_competitions' => 0])
            ->assertSessionHasErrors('number_of_competitions');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'max_players_per_competition' => -1])
            ->assertSessionHasErrors('max_players_per_competition');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'number_of_competitions' => '1.5'])
            ->assertSessionHasErrors('number_of_competitions');
        $this->post(route('admin.subscription-packages.store'), [...$base, 'is_trial' => '1', 'price' => '-1.00'])
            ->assertSessionHasErrors('price');
    }

    public function test_trial_price_zero_and_all_supported_duration_units_are_accepted(): void
    {
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        foreach (['days', 'months', 'years'] as $index => $unit) {
            $this->actingAs($admin)->post(route('admin.subscription-packages.store'), [
                'group_key' => 'club_venue', 'name' => ucfirst($unit), 'price' => '0.00',
                'duration_unit' => $unit, 'duration_value' => $index + 1,
                'number_of_competitions' => 3, 'max_players_per_competition' => 16,
                'is_trial' => '1', 'is_active' => '1', 'sort_order' => $index,
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(3, SubscriptionPackage::query()->count());
        $this->assertSame(3, SubscriptionPackage::query()->where('is_trial', true)->count());
    }

    public function test_admin_can_create_and_update_a_trial_package_with_a_price(): void
    {
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $payload = [
            'group_key' => 'individual', 'name' => 'Paid trial', 'price' => '9.99',
            'duration_unit' => 'days', 'duration_value' => 7,
            'number_of_competitions' => 5, 'max_players_per_competition' => 16,
            'is_trial' => '1', 'is_active' => '1', 'sort_order' => 0,
        ];

        $this->actingAs($admin)->post(route('admin.subscription-packages.store'), $payload)
            ->assertRedirect(route('admin.subscription-packages.index'))->assertSessionHasNoErrors();
        $package = SubscriptionPackage::where('name', 'Paid trial')->firstOrFail();
        $this->assertTrue($package->is_trial);
        $this->assertSame('9.99', $package->price);

        $this->put(route('admin.subscription-packages.update', $package), [...$payload, 'price' => '12.50'])
            ->assertRedirect(route('admin.subscription-packages.index'))->assertSessionHasNoErrors();
        $this->assertSame('12.50', $package->fresh()->price);
        $this->assertTrue($package->fresh()->is_trial);
    }

    public function test_legacy_package_with_unconfigured_limits_remains_editable(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $package = $this->package([
            'number_of_competitions' => null,
            'max_players_per_competition' => null,
        ]);

        $this->actingAs($admin)->get(route('admin.subscription-packages.edit', $package))
            ->assertOk()
            ->assertSee('Number of Competitions')
            ->assertSee('Maximum Players per Competition');

        $this->put(route('admin.subscription-packages.update', $package), [
            'group_key' => $package->group_key,
            'name' => 'Legacy package edited',
            'description' => null,
            'price' => '5.00',
            'duration_unit' => 'months',
            'duration_value' => 1,
            'number_of_competitions' => '',
            'max_players_per_competition' => '',
            'is_trial' => '0',
            'is_active' => '1',
            'sort_order' => 0,
        ])->assertRedirect(route('admin.subscription-packages.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('subscription_packages', [
            'id' => $package->id,
            'name' => 'Legacy package edited',
            'number_of_competitions' => null,
            'max_players_per_competition' => null,
        ]);
    }

    public function test_admin_can_activate_deactivate_and_delete_packages(): void
    {
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $package = $this->package(['is_active' => true]);

        $this->actingAs($admin)->patch(route('admin.subscription-packages.status', $package), ['is_active' => '0'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertFalse($package->fresh()->is_active);
        $this->assertDatabaseHas('admin_audits', ['action' => 'subscription_package.deactivated', 'target_id' => $package->id]);

        $this->patch(route('admin.subscription-packages.status', $package), ['is_active' => '1'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertTrue($package->fresh()->is_active);

        $this->delete(route('admin.subscription-packages.destroy', $package))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('subscription_packages', ['id' => $package->id]);
        $this->assertDatabaseHas('admin_audits', ['action' => 'subscription_package.deleted', 'target_id' => $package->id]);
    }

    public function test_database_references_prevent_package_deletion(): void
    {
        Schema::create('test_package_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_package_id')->constrained('subscription_packages')->restrictOnDelete();
        });
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $package = $this->package();
        DB::table('test_package_references')->insert(['subscription_package_id' => $package->id]);

        $this->actingAs($admin)->delete(route('admin.subscription-packages.destroy', $package))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseHas('subscription_packages', ['id' => $package->id]);
    }

    public function test_search_group_status_trial_filters_and_pagination_are_server_side(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['type' => 'admin', 'status' => 'ACTIVE']);
        $matching = $this->package(['group_key' => 'individual', 'name' => 'Starter access', 'is_trial' => true, 'is_active' => true]);
        $this->package(['group_key' => 'club_venue', 'name' => 'Venue Monthly', 'is_trial' => false, 'is_active' => false]);

        $this->actingAs($admin)->get(route('admin.subscription-packages.index', [
            'q' => 'Starter', 'group' => 'individual', 'status' => 'active', 'trial' => 'trial',
        ]))->assertOk()->assertSee('Starter access')->assertDontSee('Venue Monthly');

        for ($i = 0; $i < 21; $i++) {
            $this->package(['name' => 'Pagination '.$i]);
        }
        $this->get(route('admin.subscription-packages.index'))->assertOk()->assertSee('Next');
        $this->assertSame(23, SubscriptionPackage::query()->count());
        $this->assertNotNull($matching->id);
    }

    private function package(array $overrides = []): SubscriptionPackage
    {
        static $sequence = 0;
        $sequence++;

        return SubscriptionPackage::query()->create(array_merge([
            'group_key' => 'individual',
            'name' => 'Package '.$sequence,
            'price' => '5.00',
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
