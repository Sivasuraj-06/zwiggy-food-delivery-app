<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_a_customer_and_ignores_a_role_field(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Asha', 'email' => 'asha@example.com', 'phone' => '9876543210',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'role' => 'admin',   // privilege-escalation attempt
        ])->assertCreated()->assertJsonPath('data.role', 'customer');

        $this->assertSame(Role::Customer, User::where('email', 'asha@example.com')->value('role'));
    }

    public function test_register_rejects_weak_password_and_duplicate_email(): void
    {
        User::factory()->create(['email' => 'dup@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'X', 'email' => 'dup@example.com', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonValidationErrorFor('email', 'error.details')
            ->assertJsonValidationErrorFor('password', 'error.details');
    }

    public function test_login_returns_access_and_refresh_tokens(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token_type', 'access_token', 'expires_in', 'refresh_token', 'user' => ['id', 'role']]]);
    }

    public function test_login_failures_are_generic(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        $wrongPassword = $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'nope']);
        $unknownUser = $this->postJson('/api/v1/auth/login', ['email' => 'ghost@example.com', 'password' => 'nope']);

        $wrongPassword->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
        $unknownUser->assertStatus(401);
        $this->assertSame($wrongPassword->json('error.message'), $unknownUser->json('error.message'));
    }

    public function test_login_is_locked_after_repeated_failures(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'bad'])->assertStatus(401);
        }

        // Even the correct password is refused while locked out.
        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'password'])
            ->assertStatus(429)->assertJsonPath('error.code', 'TOO_MANY_ATTEMPTS');
    }

    public function test_refresh_token_rotates_and_reuse_revokes_the_whole_family(): void
    {
        User::factory()->create(['email' => 'a@example.com']);
        $first = $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'password'])->json('data.refresh_token');

        $second = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $first])->assertOk()->json('data.refresh_token');
        $this->assertNotSame($first, $second);

        // Replaying the already-used token is treated as theft...
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $first])
            ->assertStatus(401)->assertJsonPath('error.code', 'INVALID_REFRESH_TOKEN');

        // ...so the legitimately rotated token is dead too.
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $second])->assertStatus(401);
    }

    public function test_refresh_tokens_are_stored_hashed(): void
    {
        User::factory()->create(['email' => 'a@example.com']);
        $plain = $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'password'])->json('data.refresh_token');

        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => $plain]);
        $this->assertSame(hash('sha256', $plain), RefreshToken::first()->token_hash);
    }

    public function test_protected_routes_use_the_json_error_envelope(): void
    {
        $this->getJson('/api/v1/orders')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED')
            ->assertJsonStructure(['error' => ['code', 'message', 'request_id']]);

        $this->getJson('/api/v1/does-not-exist')->assertStatus(404)->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_unverified_email_cannot_use_the_cart(): void
    {
        $this->loginAs(User::factory()->unverified()->create());

        $this->getJson('/api/v1/cart')->assertStatus(403)->assertJsonPath('error.code', 'EMAIL_NOT_VERIFIED');
    }

    public function test_every_response_carries_a_request_id(): void
    {
        $res = $this->getJson('/api/v1/restaurants', ['X-Request-Id' => 'trace-abc-12345']);

        $res->assertHeader('X-Request-Id', 'trace-abc-12345');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    private function loginAs(User $user): void
    {
        \Laravel\Sanctum\Sanctum::actingAs($user, ['*']);
    }
}
