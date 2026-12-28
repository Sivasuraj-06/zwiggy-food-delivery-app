<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use App\Services\Staff\StaffProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class StaffAndPortalTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    private function login(string $email, ?string $portal): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/auth/login', array_filter(['email' => $email, 'password' => 'password', 'portal' => $portal]));
    }

    public function test_each_login_page_only_admits_its_own_role(): void
    {
        foreach (['customer' => 'customer', 'owner' => 'restaurant', 'delivery' => 'delivery', 'admin' => 'admin'] as $role => $portal) {
            User::factory()->role($role)->create(['email' => "{$role}@example.com"]);
        }

        foreach (['customer' => 'customer', 'owner' => 'restaurant', 'delivery' => 'delivery', 'admin' => 'admin'] as $role => $portal) {
            $this->login("{$role}@example.com", $portal)->assertOk()->assertJsonPath('data.user.role', $role);
        }

        // Wrong door: same generic failure as a wrong password, so nothing leaks about which accounts exist.
        $this->login('owner@example.com', 'customer')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
        $this->login('customer@example.com', 'restaurant')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
        $this->login('delivery@example.com', 'admin')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
        $this->login('admin@example.com', 'delivery')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_an_unknown_portal_is_rejected_and_no_portal_still_works(): void
    {
        User::factory()->role('owner')->create(['email' => 'o@example.com']);

        $this->login('o@example.com', 'superuser')->assertStatus(422);
        $this->login('o@example.com', null)->assertOk();
    }

    public function test_provisioning_gives_every_restaurant_its_own_owner_and_is_repeatable(): void
    {
        $shared = User::factory()->role('owner')->create(['email' => 'owner@zwiggy.test']);
        $a = Restaurant::factory()->create(['owner_id' => $shared->id, 'slug' => 'italian-den', 'name' => 'Italian Den']);
        $b = Restaurant::factory()->create(['owner_id' => $shared->id, 'slug' => 'mexicano', 'name' => 'Mexicano']);

        $this->artisan('staff:provision')->assertSuccessful();
        $this->artisan('staff:provision')->assertSuccessful();

        $ownerA = User::where('email', 'italian-den@zwiggy.test')->firstOrFail();
        $ownerB = User::where('email', 'mexicano@zwiggy.test')->firstOrFail();
        $this->assertNotSame($ownerA->id, $ownerB->id);
        $this->assertSame($ownerA->id, $a->fresh()->owner_id);
        $this->assertSame($ownerB->id, $b->fresh()->owner_id);
        $this->assertSame(1, User::where('email', 'courier1@zwiggy.test')->count());
        $this->assertFalse((bool) $shared->fresh()->is_active);

        // Each owner's kitchen lists only their restaurant.
        $this->loginAs($ownerA);
        $this->getJson('/api/v1/owner/restaurants')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);
    }

    public function test_provisioning_never_takes_over_a_real_partners_restaurant(): void
    {
        $real = User::factory()->role('owner')->create(['email' => 'chef@realplace.in']);
        $r = Restaurant::factory()->create(['owner_id' => $real->id, 'slug' => 'real-place']);

        $this->artisan('staff:provision')->assertSuccessful();

        $this->assertSame($real->id, $r->fresh()->owner_id);
        $this->assertDatabaseMissing('users', ['email' => 'real-place@zwiggy.test']);
    }

    public function test_provisioning_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('staff:provision')->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'admin@zwiggy.test']);
    }

    public function test_only_admins_can_see_the_team_list(): void
    {
        $owner = User::factory()->role('owner')->create();
        $r = Restaurant::factory()->create(['owner_id' => $owner->id]);
        User::factory()->role('delivery')->create(['email' => 'rider@example.com']);

        $this->loginAs(User::factory()->create());
        $this->getJson('/api/v1/admin/staff')->assertStatus(403);
        $this->loginAs($owner);
        $this->getJson('/api/v1/admin/staff')->assertStatus(403);

        $this->loginAs(User::factory()->role('admin')->create());
        $this->getJson('/api/v1/admin/staff')->assertOk()
            ->assertJsonPath('data.restaurants.0.owner.email', $owner->email)
            ->assertJsonPath('data.couriers.0.email', 'rider@example.com');
    }
}
