<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use App\Services\Geocoder;
use App\Models\Address;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GeocodingTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\BuildsShop;

    protected function setUp(): void
    {
        parent::setUp();
        config(['zwiggy.geocoding.enabled' => true]);
        Notification::fake();
    }

    private function fakeHit(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '12.9301', 'lon' => '79.1502']])]);
    }

    private function apply(array $over = [])
    {
        return $this->postJson('/api/v1/partners/restaurants', $over + [
            'owner_name' => 'Kavya Rao', 'email' => 'kavya@spice.in', 'phone' => '9876543210',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'restaurant_name' => 'Spice Route', 'cuisine' => 'South Indian', 'address' => '4 Temple Street, Vellore',
        ]);
    }

    public function test_the_geocoder_returns_a_point_and_caches_it(): void
    {
        $this->fakeHit();

        $this->assertSame([12.9301, 79.1502], app(Geocoder::class)->locate(['4 Temple Street', 'Vellore']));
        app(Geocoder::class)->locate(['4 Temple Street', 'Vellore']);

        Http::assertSentCount(1);
    }

    public function test_the_geocoder_returns_null_when_nothing_is_found_or_the_service_fails(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
        $this->assertNull(app(Geocoder::class)->locate(['Nowhere at all']));

        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('', 500)]);
        $this->assertNull(app(Geocoder::class)->locate(['Another unknown place']));
    }

    public function test_a_new_restaurant_is_placed_on_the_map_from_its_address(): void
    {
        $this->fakeHit();

        $this->apply()->assertCreated();

        $r = Restaurant::where('name', 'Spice Route')->firstOrFail();
        $this->assertEqualsWithDelta(12.9301, $r->latitude, 0.0001);
        $this->assertEqualsWithDelta(79.1502, $r->longitude, 0.0001);
    }

    public function test_a_pin_supplied_with_the_application_wins_over_the_lookup(): void
    {
        $this->fakeHit();

        $this->apply(['latitude' => 13.01, 'longitude' => 80.02])->assertCreated();

        $this->assertEqualsWithDelta(13.01, Restaurant::where('name', 'Spice Route')->value('latitude'), 0.0001);
        Http::assertNothingSent();
    }

    public function test_applying_still_works_when_the_lookup_fails(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('', 503)]);

        $this->apply()->assertCreated();

        $this->assertNull(Restaurant::where('name', 'Spice Route')->value('latitude'));
    }

    public function test_a_customer_address_is_placed_on_the_map_unless_they_pinned_it(): void
    {
        $this->fakeHit();
        Sanctum::actingAs(User::factory()->create());
        $body = ['label' => 'Home', 'line1' => '12 Gandhi Road', 'city' => 'Vellore', 'pincode' => '632004', 'phone' => '9876543210'];

        $this->postJson('/api/v1/addresses', $body)->assertCreated()->assertJsonPath('data.latitude', 12.9301);

        $this->postJson('/api/v1/addresses', $body + ['latitude' => 12.5, 'longitude' => 79.5])
            ->assertCreated()->assertJsonPath('data.latitude', 12.5);
    }

    public function test_old_addresses_without_a_point_get_one_when_listed(): void
    {
        $this->fakeHit();
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $a = Address::factory()->create(['user_id' => $user->id, 'latitude' => null, 'longitude' => null]);

        $this->getJson('/api/v1/addresses')->assertOk()->assertJsonPath('data.0.latitude', 12.9301);
        $this->assertEqualsWithDelta(12.9301, $a->fresh()->latitude, 0.0001);
    }

    public function test_an_old_order_without_a_destination_gets_one_when_opened(): void
    {
        $this->fakeHit();
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        [, $item] = $this->makeShop();
        $addr = Address::factory()->create(['user_id' => $user->id, 'latitude' => null, 'longitude' => null]);
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);        // nothing found while ordering
        $id = $this->placeOrder($user, $item, 1, ['address_id' => $addr->id])->assertCreated()->json('data.id');
        $this->assertNull(\App\Models\Order::find($id)->delivery_latitude);
        $this->fakeHit();
        \Illuminate\Support\Facades\Cache::flush();
        $order = (object) ['id' => $id];

        $this->getJson('/api/v1/orders/'.$order->id)->assertOk()->assertJsonPath('data.delivery.latitude', 12.9301);
    }
}
