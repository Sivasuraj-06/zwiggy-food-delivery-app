<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use App\Notifications\PartnerDecisionNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class PartnerApplicationTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private function applyRestaurant(array $over = [])
    {
        return $this->postJson('/api/v1/partners/restaurants', $over + [
            'owner_name' => 'Kavya Rao', 'email' => 'kavya@spice.in', 'phone' => '9876543210',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'restaurant_name' => 'Spice Route', 'cuisine' => 'South Indian', 'address' => '4 Temple Street, Vellore',
        ]);
    }

    private function login(string $email, string $portal, string $password = 'Secret123')
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password, 'portal' => $portal]);
    }

    private function admin(): User
    {
        $admin = User::factory()->role('admin')->create();
        $this->loginAs($admin);

        return $admin;
    }

    public function test_a_restaurant_application_creates_a_pending_closed_restaurant_that_customers_cannot_see(): void
    {
        Notification::fake();

        $this->applyRestaurant()->assertCreated();

        $restaurant = Restaurant::where('name', 'Spice Route')->firstOrFail();
        $this->assertSame('pending', $restaurant->approval_status);
        $this->assertFalse($restaurant->is_open);
        $this->assertSame('pending', User::where('email', 'kavya@spice.in')->value('approval_status'));

        $this->getJson('/api/v1/restaurants')->assertOk()->assertJsonMissing(['name' => 'Spice Route']);
        $this->getJson("/api/v1/restaurants/{$restaurant->slug}")->assertStatus(404);
    }

    public function test_applying_cannot_grant_a_role_or_approval(): void
    {
        Notification::fake();

        $this->applyRestaurant(['role' => 'admin', 'approval_status' => 'approved', 'is_active' => true])->assertCreated();

        $user = User::where('email', 'kavya@spice.in')->firstOrFail();
        $this->assertSame('owner', $user->role->value);
        $this->assertSame('pending', $user->approval_status);
    }

    public function test_application_validation(): void
    {
        User::factory()->create(['email' => 'taken@x.in']);

        $this->applyRestaurant(['email' => 'taken@x.in', 'password' => 'short', 'password_confirmation' => 'short', 'phone' => '123'])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('email', 'error.details')
            ->assertJsonValidationErrorFor('password', 'error.details')
            ->assertJsonValidationErrorFor('phone', 'error.details');

        $this->postJson('/api/v1/partners/couriers', ['name' => 'X', 'email' => 'c@x.in', 'phone' => '9876543210', 'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'vehicle' => 'rocket'])
            ->assertStatus(422)->assertJsonValidationErrorFor('vehicle', 'error.details');
    }

    public function test_a_pending_partner_cannot_log_in_but_a_wrong_password_reveals_nothing(): void
    {
        Notification::fake();
        $this->applyRestaurant()->assertCreated();

        $this->login('kavya@spice.in', 'restaurant')->assertStatus(403)->assertJsonPath('error.code', 'ACCOUNT_PENDING');
        $this->login('kavya@spice.in', 'restaurant', 'WrongPass1')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_approving_a_restaurant_makes_it_live_and_lets_the_owner_in(): void
    {
        Notification::fake();
        $this->applyRestaurant()->assertCreated();
        $restaurant = Restaurant::where('name', 'Spice Route')->firstOrFail();
        $owner = User::where('email', 'kavya@spice.in')->firstOrFail();

        $this->admin();
        $this->getJson('/api/v1/admin/applications')->assertOk()
            ->assertJsonPath('data.restaurants.0.name', 'Spice Route')
            ->assertJsonPath('data.restaurants.0.owner.email', 'kavya@spice.in');
        $this->postJson("/api/v1/admin/applications/restaurants/{$restaurant->id}/approve")->assertOk()->assertJsonPath('data.approval_status', 'approved');

        Notification::assertSentTo($owner, PartnerDecisionNotification::class, fn ($n) => $n->approved);
        $this->assertTrue($restaurant->fresh()->is_open);
        $this->getJson('/api/v1/restaurants')->assertJsonFragment(['name' => 'Spice Route']);
        $this->login('kavya@spice.in', 'restaurant')->assertOk()->assertJsonPath('data.user.role', 'owner');
        $this->getJson('/api/v1/admin/applications')->assertJsonCount(0, 'data.restaurants');
    }

    public function test_a_rejected_application_stays_hidden_and_cannot_log_in(): void
    {
        Notification::fake();
        $this->applyRestaurant()->assertCreated();
        $restaurant = Restaurant::where('name', 'Spice Route')->firstOrFail();

        $this->admin();
        $this->postJson("/api/v1/admin/applications/restaurants/{$restaurant->id}/reject")->assertOk();

        Notification::assertSentTo(User::where('email', 'kavya@spice.in')->first(), PartnerDecisionNotification::class, fn ($n) => ! $n->approved);
        $this->login('kavya@spice.in', 'restaurant')->assertStatus(403)->assertJsonPath('error.code', 'ACCOUNT_REJECTED');
        $this->getJson("/api/v1/restaurants/{$restaurant->slug}")->assertStatus(404);
        $this->postJson("/api/v1/admin/applications/restaurants/{$restaurant->id}/approve")->assertStatus(409)->assertJsonPath('error.code', 'ALREADY_DECIDED');
    }

    public function test_courier_applications_follow_the_same_path(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/partners/couriers', [
            'name' => 'Imran Khan', 'email' => 'imran@ride.in', 'phone' => '9123456789',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'vehicle' => 'bike',
        ])->assertCreated();

        $courier = User::where('email', 'imran@ride.in')->firstOrFail();
        $this->assertSame('delivery', $courier->role->value);
        $this->login('imran@ride.in', 'delivery')->assertStatus(403)->assertJsonPath('error.code', 'ACCOUNT_PENDING');

        $this->admin();
        $this->getJson('/api/v1/admin/applications')->assertJsonPath('data.couriers.0.vehicle', 'bike');
        $this->postJson("/api/v1/admin/applications/couriers/{$courier->id}/approve")->assertOk();

        $this->login('imran@ride.in', 'delivery')->assertOk()->assertJsonPath('data.user.role', 'delivery');
    }

    public function test_only_admins_can_decide_applications(): void
    {
        Notification::fake();
        $this->applyRestaurant()->assertCreated();
        $restaurant = Restaurant::where('name', 'Spice Route')->firstOrFail();

        $this->loginAs(User::factory()->create());
        $this->postJson("/api/v1/admin/applications/restaurants/{$restaurant->id}/approve")->assertStatus(403);
        $this->loginAs(User::factory()->role('owner')->create());
        $this->getJson('/api/v1/admin/applications')->assertStatus(403);
        $this->assertSame('pending', $restaurant->fresh()->approval_status);
    }

    public function test_a_customer_cannot_order_from_a_restaurant_that_is_not_approved(): void
    {
        Notification::fake();
        $this->applyRestaurant()->assertCreated();
        $restaurant = Restaurant::where('name', 'Spice Route')->firstOrFail();
        $restaurant->forceFill(['is_open' => true])->save();   // even if something wrongly opened it
        $item = MenuItem::factory()->create(['restaurant_id' => $restaurant->id]);

        $this->addToCart(User::factory()->create(), $item)->assertStatus(409);
    }

    public function test_an_approved_owner_adding_another_restaurant_waits_for_approval_too(): void
    {
        $owner = User::factory()->role('owner')->create();
        $this->loginAs($owner);

        $id = $this->postJson('/api/v1/owner/restaurants', ['name' => 'Second Kitchen', 'cuisine' => 'Thai', 'is_open' => true])
            ->assertCreated()->assertJsonPath('data.approval_status', 'pending')->assertJsonPath('data.is_open', false)->json('data.id');

        $this->putJson("/api/v1/owner/restaurants/{$id}", ['is_open' => true])->assertStatus(409)->assertJsonPath('error.code', 'NOT_APPROVED');
    }
}
