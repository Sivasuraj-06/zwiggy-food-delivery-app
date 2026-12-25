<?php

namespace App\Services\Staff;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

/**
 * Predefined partner logins for development and testing: one owner per restaurant, a few couriers and an admin.
 * Idempotent: running it again only fills gaps. Never used in production (real partners will enroll themselves).
 */
class StaffProvisioner
{
    public const PASSWORD = 'password';

    public const DOMAIN = '@zwiggy.test';

    /** @var list<array{string,string}> */
    private const COURIERS = [
        ['delivery'.self::DOMAIN, 'Demo Courier'],
        ['courier1'.self::DOMAIN, 'Ravi Kumar'],
        ['courier2'.self::DOMAIN, 'Meena Iyer'],
        ['courier3'.self::DOMAIN, 'Arjun Das'],
    ];

    /** @return list<array{role:string,name:string,email:string,works_at:string}> */
    public function run(): array
    {
        return Model::unguarded(function () {
            $rows = [];
            $hash = Hash::make(self::PASSWORD);

            $upsert = fn (string $email, string $name, string $role) => User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => $hash, 'phone' => '9876543210', 'role' => $role, 'email_verified_at' => now(), 'is_active' => true],
            );

            $admin = $upsert('admin'.self::DOMAIN, 'Zwiggy Admin', 'admin');
            $rows[] = ['role' => 'admin', 'name' => $admin->name, 'email' => $admin->email, 'works_at' => 'Whole platform'];

            foreach (Restaurant::orderBy('id')->get() as $restaurant) {
                $current = $restaurant->owner_id ? User::find($restaurant->owner_id) : null;

                // Only take over restaurants that still belong to a demo account. A real partner's restaurant is never touched.
                $isDemoOwned = $current === null || str_ends_with($current->email, self::DOMAIN);
                $email = $restaurant->slug.self::DOMAIN;

                if (! $isDemoOwned) {
                    $rows[] = ['role' => 'owner', 'name' => $current->name, 'email' => $current->email, 'works_at' => $restaurant->name];

                    continue;
                }

                $owner = $upsert($email, $restaurant->name.' Owner', 'owner');
                if ($restaurant->owner_id !== $owner->id) {
                    $restaurant->owner_id = $owner->id;
                    $restaurant->save();
                }
                $rows[] = ['role' => 'owner', 'name' => $owner->name, 'email' => $owner->email, 'works_at' => $restaurant->name];
            }

            foreach (self::COURIERS as [$email, $name]) {
                $courier = $upsert($email, $name, 'delivery');
                $rows[] = ['role' => 'delivery', 'name' => $courier->name, 'email' => $courier->email, 'works_at' => 'Deliveries'];
            }

            // The first-generation demo owner no longer owns anything; retire it so nobody logs in to an empty kitchen.
            $legacy = User::where('email', 'owner'.self::DOMAIN)->first();
            if ($legacy && ! Restaurant::where('owner_id', $legacy->id)->exists()) {
                $legacy->forceFill(['is_active' => false])->save();
            }

            return $rows;
        });
    }
}
