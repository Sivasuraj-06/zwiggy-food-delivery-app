<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $created = [];

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            @unlink(public_path($path));
        }
        parent::tearDown();
    }

    private function loginAs(User $user): void
    {
        \Laravel\Sanctum\Sanctum::actingAs($user, ['*']);
    }

    private function track(?string $path): ?string
    {
        if ($path) {
            $this->created[] = $path;
        }

        return $path;
    }

    private function dish(User $owner): MenuItem
    {
        $restaurant = Restaurant::factory()->create(['owner_id' => $owner->id]);

        return MenuItem::factory()->create(['restaurant_id' => $restaurant->id]);
    }

    public function test_an_owner_can_upload_and_replace_a_dish_photo(): void
    {
        $owner = User::factory()->role('owner')->create();
        $dish = $this->dish($owner);
        $this->loginAs($owner);

        $first = $this->track($this->postJson("/api/v1/owner/menu-items/{$dish->id}/image", ['image' => UploadedFile::fake()->image('a.jpg', 1600, 1200)])
            ->assertOk()->json('data.image'));
        $this->assertStringStartsWith('uploads/dishes/', $first);
        $this->assertFileExists(public_path($first));
        [$w, $h] = getimagesize(public_path($first));
        $this->assertLessThanOrEqual(1200, $w);
        $this->assertEqualsWithDelta(4 / 3, $w / $h, 0.02);   // dish photos are cropped to 4:3

        $second = $this->track($this->postJson("/api/v1/owner/menu-items/{$dish->id}/image", ['image' => UploadedFile::fake()->image('b.png', 500, 500)])
            ->assertOk()->json('data.image'));
        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist(public_path($first));          // the replaced picture is cleaned up

        $this->deleteJson("/api/v1/owner/menu-items/{$dish->id}/image")->assertOk()->assertJsonPath('data.image', null);
        $this->assertFileDoesNotExist(public_path($second));
    }

    public function test_uploads_are_checked(): void
    {
        $owner = User::factory()->role('owner')->create();
        $dish = $this->dish($owner);
        $this->loginAs($owner);

        $this->postJson("/api/v1/owner/menu-items/{$dish->id}/image", ['image' => UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf')])->assertStatus(422);
        $this->postJson("/api/v1/owner/menu-items/{$dish->id}/image", ['image' => UploadedFile::fake()->image('tiny.jpg', 40, 40)])->assertStatus(422);
        $this->postJson("/api/v1/owner/menu-items/{$dish->id}/image", [])->assertStatus(422);
        $this->assertNull($dish->fresh()->image);
    }

    public function test_an_owner_cannot_change_another_owners_pictures(): void
    {
        $dish = $this->dish(User::factory()->role('owner')->create());
        $restaurantId = $dish->restaurant_id;
        $this->loginAs(User::factory()->role('owner')->create());

        $this->postJson("/api/v1/owner/menu-items/{$dish->id}/image", ['image' => UploadedFile::fake()->image('a.jpg', 400, 400)])->assertStatus(403);
        $this->postJson("/api/v1/owner/restaurants/{$restaurantId}/images/logo", ['image' => UploadedFile::fake()->image('a.jpg', 400, 400)])->assertStatus(403);
        $this->loginAs(User::factory()->create());
        $this->postJson("/api/v1/owner/menu-items/{$dish->id}/image", ['image' => UploadedFile::fake()->image('a.jpg', 400, 400)])->assertStatus(403);
    }

    public function test_an_owner_can_set_the_logo_and_cover(): void
    {
        $owner = User::factory()->role('owner')->create();
        $restaurant = Restaurant::factory()->create(['owner_id' => $owner->id]);
        $this->loginAs($owner);

        $logo = $this->track($this->postJson("/api/v1/owner/restaurants/{$restaurant->id}/images/logo", ['image' => UploadedFile::fake()->image('l.png', 600, 600)])
            ->assertOk()->json('data.logo'));
        $cover = $this->track($this->postJson("/api/v1/owner/restaurants/{$restaurant->id}/images/cover", ['image' => UploadedFile::fake()->image('c.jpg', 2400, 1200)])
            ->assertOk()->json('data.image'));

        $this->assertFileExists(public_path($logo));
        $this->assertFileExists(public_path($cover));
        [$lw, $lh] = getimagesize(public_path($logo));
        $this->assertSame($lw, $lh);                                          // logos are square
        [$cw, $ch] = getimagesize(public_path($cover));
        $this->assertEqualsWithDelta(3.0, $cw / $ch, 0.02);                   // covers are 3:1
        $this->postJson("/api/v1/owner/restaurants/{$restaurant->id}/images/banner", ['image' => UploadedFile::fake()->image('c.jpg', 400, 400)])->assertStatus(404);

        $this->deleteJson("/api/v1/owner/restaurants/{$restaurant->id}/images/logo")->assertOk()->assertJsonPath('data.logo', null);
        $this->assertFileDoesNotExist(public_path($logo));
    }

    public function test_a_new_restaurant_can_attach_its_logo_when_applying(): void
    {
        Notification::fake();

        $this->post('/api/v1/partners/restaurants', [
            'owner_name' => 'Kavya Rao', 'email' => 'kavya@spice.in', 'phone' => '9876543210',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
            'restaurant_name' => 'Spice Route', 'cuisine' => 'South Indian', 'address' => '4 Temple Street, Vellore',
            'logo' => UploadedFile::fake()->image('logo.png', 500, 500),
        ], ['Accept' => 'application/json'])->assertCreated();

        $logo = $this->track(Restaurant::where('name', 'Spice Route')->value('logo'));
        $this->assertStringStartsWith('uploads/restaurants/', $logo);
        $this->assertFileExists(public_path($logo));
    }
}
