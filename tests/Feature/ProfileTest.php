<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_role_can_edit_their_name_and_phone_but_not_their_email_or_role(): void
    {
        foreach (['customer', 'owner', 'delivery', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            Sanctum::actingAs($user);

            $this->patchJson('/api/v1/auth/profile', ['name' => 'New Name', 'phone' => '9123456789', 'email' => 'x@y.z', 'role' => 'admin'])
                ->assertOk()->assertJsonPath('data.name', 'New Name')->assertJsonPath('data.phone', '9123456789');

            $fresh = $user->fresh();
            $this->assertSame($role, $fresh->role->value);
            $this->assertNotSame('x@y.z', $fresh->email);
        }
    }

    public function test_profile_validation(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson('/api/v1/auth/profile', ['name' => '', 'phone' => '12345'])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('name', 'error.details')
            ->assertJsonValidationErrorFor('phone', 'error.details');
    }

    public function test_changing_the_password_needs_the_current_one_and_signs_everything_out(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPass123')]);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/password', ['current_password' => 'wrong', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertStatus(422)->assertJsonValidationErrorFor('current_password', 'error.details');

        $this->putJson('/api/v1/auth/password', ['current_password' => 'OldPass123', 'password' => 'OldPass123', 'password_confirmation' => 'OldPass123'])
            ->assertStatus(422)->assertJsonValidationErrorFor('password', 'error.details');

        $this->putJson('/api/v1/auth/password', ['current_password' => 'OldPass123', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertOk();

        $this->assertTrue(Hash::check('NewPass123', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_a_customer_can_make_an_address_the_default_and_delete_one(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $a = Address::factory()->create(['user_id' => $user->id, 'is_default' => true]);
        $b = Address::factory()->create(['user_id' => $user->id, 'is_default' => false]);

        $this->postJson("/api/v1/addresses/{$b->id}/default")->assertOk()->assertJsonPath('data.is_default', true);
        $this->assertFalse($a->fresh()->is_default);

        $this->deleteJson("/api/v1/addresses/{$b->id}")->assertNoContent();
        $this->assertTrue($a->fresh()->is_default, 'the remaining address becomes the default');
    }

    public function test_nobody_can_touch_someone_elses_address(): void
    {
        $other = Address::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/addresses/{$other->id}/default")->assertNotFound();
        $this->deleteJson("/api/v1/addresses/{$other->id}")->assertNotFound();
    }
}
