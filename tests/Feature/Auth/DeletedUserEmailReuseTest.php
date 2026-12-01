<?php

namespace Tests\Feature\Auth;

use App\Models\ForgetPassword;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DeletedUserEmailReuseTest extends TestCase
{
    public function test_deleted_account_email_can_be_registered_without_restoring_old_account_or_reset_code(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['type' => 'admin']);
        $old = User::factory()->create(['email' => 'reused@example.test']);
        ForgetPassword::create(['email' => $old->email, 'user_id' => $old->id, 'code' => '1234', 'expires_at' => now()->addMinutes(10)]);
        $this->actingAs($admin)->delete('/admin/users/'.$old->id)->assertRedirect();
        $this->assertSoftDeleted('users', ['id' => $old->id, 'email' => $old->email]);
        $this->assertDatabaseMissing('forget_passwords', ['email' => $old->email]);

        $this->postJson('/api/auth/register', ['name' => 'New account', 'email' => $old->email, 'password' => 'password123', 'password_confirmation' => 'password123'])->assertCreated();
        $new = User::where('email', $old->email)->firstOrFail();
        $this->assertNotEquals($old->id, $new->id);
        $this->assertSame('BLOCKED', $old->fresh()->status);
        $this->postJson('/api/auth/verify-forget-password', ['email' => $old->email, 'code' => '1234', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertUnprocessable();
        $this->postJson('/api/auth/register', ['name' => 'Duplicate', 'email' => $old->email, 'password' => 'password123', 'password_confirmation' => 'password123'])->assertUnprocessable();
    }

    public function test_admin_can_create_user_with_deleted_email_and_cannot_duplicate_active_email(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['type' => 'admin']);
        $old = User::factory()->create(['email' => 'admin-reuse@example.test']);
        $old->delete();
        $payload = ['profile_type' => 'user', 'name' => 'Replacement', 'email' => $old->email, 'password' => 'password123', 'password_confirmation' => 'password123'];
        $this->actingAs($admin)->post('/admin/users', $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => $old->email, 'name' => 'Replacement', 'deleted_at' => null]);
        $this->post('/admin/users', $payload)->assertSessionHasErrors('email');
    }

    public function test_database_rejects_duplicate_active_email_and_allows_multiple_deleted_rows(): void
    {
        $old = User::factory()->create(['email' => 'unique@example.test']);
        $old->delete();
        $new = User::factory()->create(['email' => 'unique@example.test']);
        $this->assertNotEquals($old->id, $new->id);
        $this->expectException(QueryException::class);
        User::factory()->create(['email' => 'unique@example.test']);
    }

    public function test_reset_code_bound_to_deleted_account_cannot_reset_replacement(): void
    {
        $old = User::factory()->create(['email' => 'reset-reuse@example.test']);
        $old->delete();
        $replacement = User::factory()->create(['email' => $old->email]);
        ForgetPassword::create(['email' => $old->email, 'user_id' => $old->id, 'code' => '1234', 'expires_at' => now()->addMinutes(10)]);
        $this->postJson('/api/auth/verify-forget-password', ['email' => $replacement->email, 'code' => '1234', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertUnprocessable();
    }
    public function test_deleted_pending_email_can_be_used_in_profile_and_management_creation(): void
    {
        Queue::fake();
        $old = User::factory()->create();
        $old->forceFill(['temp_email' => 'pending@example.test'])->save();
        $old->delete();
        $user = User::factory()->create();
        $this->actingAsApi($user)->putJson('/api/profile/email', ['email' => 'pending@example.test'])->assertOk();
        $this->assertSame('pending@example.test', $user->fresh()->temp_email);
        $user->forceFill(['temp_email' => null])->save();
        $admin = User::factory()->create(['type' => 'admin']);
        $this->actingAs($admin)->post('/admin/management-users', ['name' => 'New Manager', 'email' => 'pending@example.test', 'password' => 'password12345', 'password_confirmation' => 'password12345'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'pending@example.test', 'type' => 'management', 'deleted_at' => null]);
    }

}
