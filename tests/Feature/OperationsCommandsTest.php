<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class OperationsCommandsTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    public function test_user_verify_command_marks_the_email_verified(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'new@example.com']);

        $this->artisan('user:verify', ['email' => 'new@example.com'])->assertSuccessful();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_user_verify_command_reports_an_unknown_email(): void
    {
        $this->artisan('user:verify', ['email' => 'nobody@example.com'])->assertFailed();
    }

    public function test_verification_link_opened_in_a_browser_redirects_into_the_app(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.browser', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->get($url)->assertRedirect();

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_still_answers_json_for_api_clients(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->getJson($url)->assertOk()->assertJsonPath('message', 'Email verified.');
    }

    public function test_the_verification_email_points_at_the_browser_link(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();

        \Illuminate\Support\Facades\Notification::assertSentTo($user, \Illuminate\Auth\Notifications\VerifyEmail::class, function ($n) use ($user) {
            return str_contains($n->toMail($user)->actionUrl, '/verify-email/'.$user->id.'/');
        });
    }

    public function test_load_cleanup_removes_fixtures_and_leaves_real_data(): void
    {
        $owner = User::factory()->role('owner')->create();
        $fixture = Restaurant::factory()->create(['owner_id' => $owner->id, 'slug' => 'load-test-kitchen', 'name' => 'Load Test Kitchen']);
        MenuItem::factory()->create(['restaurant_id' => $fixture->id]);
        $tester = User::factory()->create(['email' => 'loadtest1@zwiggy.test']);
        $real = Restaurant::factory()->create(['owner_id' => $owner->id]);
        $customer = User::factory()->create(['email' => 'real@example.com']);

        $this->artisan('load:cleanup')->assertSuccessful();

        $this->assertDatabaseMissing('restaurants', ['id' => $fixture->id]);
        $this->assertDatabaseMissing('menu_items', ['restaurant_id' => $fixture->id]);
        $this->assertDatabaseMissing('users', ['id' => $tester->id]);
        $this->assertDatabaseHas('restaurants', ['id' => $real->id]);
        $this->assertDatabaseHas('users', ['id' => $customer->id]);
    }

    public function test_payments_check_explains_the_simulated_gateway(): void
    {
        config(['zwiggy.payments.driver' => 'simulated']);

        $this->artisan('payments:check')->expectsOutputToContain('simulated')->assertSuccessful();
    }

    public function test_a_courier_sees_what_they_carry_and_nobody_else_does(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $courier = User::factory()->role('delivery')->create();
        $rival = User::factory()->role('delivery')->create();

        $id = $this->placeOrder($customer, $item)->json('data.id');
        $this->loginAs($restaurant->owner);
        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'ACCEPTED'])->assertOk();
        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'PREPARING'])->assertOk();

        $this->loginAs($courier);
        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'OUT_FOR_DELIVERY'])->assertOk();
        $this->getJson('/api/v1/delivery/orders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);

        $this->loginAs($rival);
        $this->getJson('/api/v1/delivery/orders')->assertOk()->assertJsonCount(0, 'data');

        $this->loginAs($customer);
        $this->getJson('/api/v1/delivery/orders')->assertForbidden();
    }

    public function test_the_kitchen_queue_accepts_a_page_size(): void
    {
        [$restaurant, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $this->placeOrder($customer, $item);

        $this->loginAs($restaurant->owner);
        $this->getJson('/api/v1/owner/orders?per_page=50')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/owner/orders?per_page=500')->assertStatus(422);
    }

    public function test_only_the_owner_endpoints_expose_availability_and_stock(): void
    {
        [$restaurant, $item] = $this->makeShop(10000, 7);

        $this->getJson('/api/v1/restaurants/'.$restaurant->slug)->assertOk()
            ->assertJsonMissingPath('data.menu.0.stock')
            ->assertJsonMissingPath('data.menu.0.is_available');

        $this->loginAs($restaurant->owner);
        $this->getJson("/api/v1/owner/restaurants/{$restaurant->id}/menu-items")->assertOk()
            ->assertJsonPath('data.0.stock', 7)
            ->assertJsonPath('data.0.is_available', true);
    }

    public function test_order_emails_say_what_happened_and_link_to_the_order(): void
    {
        $user = User::factory()->create(['name' => 'Asha']);

        $mail = (new \App\Notifications\OrderStatusNotification('ZW-ABC123', 'OUT_FOR_DELIVERY', 'Italian Den', 40595, 42))->toMail($user);

        $this->assertStringContainsString('ZW-ABC123', $mail->subject);
        $this->assertSame('Your order is on the way', $mail->greeting);
        $this->assertStringEndsWith('/#/orders/42', $mail->actionUrl);
        $this->assertStringContainsString('405.95', implode(' ', $mail->introLines));
    }

    public function test_the_reset_email_links_into_the_app(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        \Illuminate\Support\Facades\Password::sendResetLink(['email' => $user->email]);

        Notification::assertSentTo($user, \Illuminate\Auth\Notifications\ResetPassword::class, function ($n) use ($user) {
            $url = $n->toMail($user)->actionUrl;

            return str_contains($url, '/#/reset?token=') && str_contains($url, urlencode($user->email));
        });
    }
}
