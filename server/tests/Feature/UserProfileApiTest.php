<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression coverage for a bug introduced by the UUID -> auto-increment
 * int id migration: UserController::canActOn() compared
 * $request->user()->id (now a native int) against the {id} route param
 * (always a string) with ===, which is never true for two differently
 * typed values that represent the same id — every self-update/self-show
 * silently failed with "User not found" even though the user existed.
 */
class UserProfileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_view_their_own_profile_by_id(): void
    {
        $user = User::factory()->create();

        $this->actingAsUser($user)
            ->getJson("/api/v1/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_a_user_can_update_their_own_profile(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        $this->actingAsUser($user)
            ->patchJson("/api/v1/users/{$user->id}", ['name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('message', 'User updated successfully')
            ->assertJsonPath('data.name', 'New Name');

        $this->assertSame('New Name', $user->fresh()->name);
    }

    public function test_a_user_cannot_update_another_users_profile(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['name' => 'Untouched']);

        $this->actingAsUser($user)
            ->patchJson("/api/v1/users/{$other->id}", ['name' => 'Hacked'])
            ->assertOk()
            ->assertJsonPath('message', 'User not found');

        $this->assertSame('Untouched', $other->fresh()->name);
    }

    public function test_an_admin_can_view_and_update_another_users_profile(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['name' => 'Original']);

        $this->actingAsUser($admin)
            ->getJson("/api/v1/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->actingAsUser($admin)
            ->patchJson("/api/v1/users/{$user->id}", ['name' => 'Updated by admin'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated by admin');
    }

    public function test_a_superadmin_can_change_a_users_role(): void
    {
        $superAdmin = User::factory()->admin()->create();
        $user = User::factory()->create(['role' => 'CUSTOMER']);

        $this->actingAsUser($superAdmin)
            ->patchJson("/api/v1/users/{$user->id}", ['role' => 'STAFF'])
            ->assertOk()
            ->assertJsonPath('data.role', 'STAFF');

        $this->assertSame('STAFF', $user->fresh()->role);
    }

    public function test_a_staff_admin_cannot_escalate_a_users_role_to_superadmin(): void
    {
        $staff = User::factory()->staff()->create();
        $user = User::factory()->create(['role' => 'CUSTOMER']);

        $this->actingAsUser($staff)
            ->patchJson("/api/v1/users/{$user->id}", ['role' => 'SUPERADMIN'])
            ->assertOk()
            ->assertJsonPath('data.role', 'CUSTOMER');

        $this->assertSame('CUSTOMER', $user->fresh()->role);
    }

    public function test_a_user_cannot_delete_their_own_account(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAsUser($user)
            ->deleteJson("/api/v1/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('message', 'You cannot delete your own account');

        $this->assertNotNull($user->fresh());
    }

    public function test_a_user_can_set_their_own_email(): void
    {
        $user = User::factory()->create(['email' => null]);

        $this->actingAsUser($user)
            ->patchJson("/api/v1/users/{$user->id}", ['email' => 'jane@example.com'])
            ->assertOk()
            ->assertJsonPath('data.email', 'jane@example.com');

        $this->assertSame('jane@example.com', $user->fresh()->email);
    }

    public function test_a_user_cannot_set_their_email_to_one_already_taken(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create(['email' => null]);

        $this->actingAsUser($user)
            ->patchJson("/api/v1/users/{$user->id}", ['email' => 'taken@example.com'])
            ->assertStatus(422);

        $this->assertNull($user->fresh()->email);
    }

    public function test_a_user_cannot_change_their_own_phone_number(): void
    {
        $user = User::factory()->create(['phone' => '9818663272']);

        $this->actingAsUser($user)
            ->patchJson("/api/v1/users/{$user->id}", ['phone' => '9876543210'])
            ->assertOk();

        $this->assertSame('9818663272', $user->fresh()->phone);
    }

    public function test_an_admin_can_change_a_users_phone_number(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9818663272']);

        $this->actingAsUser($admin)
            ->patchJson("/api/v1/users/{$user->id}", ['phone' => '9876543210'])
            ->assertOk()
            ->assertJsonPath('data.phone', '9876543210');

        $this->assertSame('9876543210', $user->fresh()->phone);
    }

    public function test_me_response_does_not_include_timestamps(): void
    {
        $user = User::factory()->create();

        $this->actingAsUser($user)->getJson('/api/v1/users/me')
            ->assertOk()
            ->assertJsonMissingPath('data.createdAt')
            ->assertJsonMissingPath('data.updatedAt')
            ->assertJsonMissingPath('data.deletedAt');
    }
}
