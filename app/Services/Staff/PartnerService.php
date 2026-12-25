<?php

namespace App\Services\Staff;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Models\Restaurant;
use App\Models\User;
use App\Notifications\PartnerDecisionNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Self-service partner sign-up. Applying can only ever create a PENDING owner or courier, never an admin and never
 * a login that can act before an admin approves it.
 */
class PartnerService
{
    public function applyRestaurant(array $d, ?\Illuminate\Http\UploadedFile $logo = null): User
    {
        // Look the address up before opening the transaction: a slow network call must not hold a DB lock.
        $point = isset($d['latitude'], $d['longitude'])
            ? [(float) $d['latitude'], (float) $d['longitude']]
            : app(\App\Services\Geocoder::class)->locate([$d['address']]);

        $logoPath = $logo ? app(\App\Services\ImageStore::class)->store($logo, 'restaurants', 500, \App\Services\ImageStore::RATIO_LOGO) : null;

        try {
            $user = DB::transaction(function () use ($d, $logoPath, $point) {
                $user = $this->makeUser($d['owner_name'], $d['email'], $d['phone'], $d['password'], Role::Owner);

                $restaurant = new Restaurant([
                    'name' => $d['restaurant_name'], 'cuisine' => $d['cuisine'], 'description' => $d['description'] ?? null,
                ]);
                $restaurant->slug = $this->uniqueSlug($d['restaurant_name']);
                $restaurant->address = $d['address'];
                $restaurant->owner_id = $user->id;
                $restaurant->is_open = false;
                $restaurant->approval_status = 'pending';
                $restaurant->logo = $logoPath;
                [$restaurant->latitude, $restaurant->longitude] = $point ?? [null, null];
                $restaurant->save();

                return $user;
            });
        } catch (\Throwable $e) {
            app(\App\Services\ImageStore::class)->delete($logoPath);

            throw $e;
        }

        $user->sendEmailVerificationNotification();

        return $user;
    }

    public function applyCourier(array $d): User
    {
        $user = DB::transaction(function () use ($d) {
            $user = $this->makeUser($d['name'], $d['email'], $d['phone'], $d['password'], Role::Delivery);
            $user->vehicle = $d['vehicle'];
            $user->save();

            return $user;
        });

        $user->sendEmailVerificationNotification();

        return $user;
    }

    public function decideRestaurant(Restaurant $restaurant, bool $approve): Restaurant
    {
        $this->assertPending($restaurant->approval_status);

        DB::transaction(function () use ($restaurant, $approve) {
            $status = $approve ? 'approved' : 'rejected';
            $restaurant->approval_status = $status;
            $restaurant->is_open = $approve;
            $restaurant->save();

            if ($restaurant->owner) {
                $restaurant->owner->forceFill(['approval_status' => $status])->save();
            }
        });

        $restaurant->owner?->notify(new PartnerDecisionNotification($approve, $restaurant->name, 'restaurant'));

        return $restaurant->refresh();
    }

    public function decideCourier(User $courier, bool $approve): User
    {
        if ($courier->role !== Role::Delivery) {
            throw ApiException::notFound('NOT_FOUND', 'Resource not found.');
        }
        $this->assertPending($courier->approval_status);

        $courier->forceFill(['approval_status' => $approve ? 'approved' : 'rejected'])->save();
        $courier->notify(new PartnerDecisionNotification($approve, 'Zwiggy delivery', 'courier'));

        return $courier->refresh();
    }

    private function assertPending(string $status): void
    {
        if ($status !== 'pending') {
            throw ApiException::conflict('ALREADY_DECIDED', 'This application was already '.$status.'.');
        }
    }

    private function makeUser(string $name, string $email, string $phone, string $password, Role $role): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => $password]);
        $user->role = $role;                 // role and status are set by code, never by request data
        $user->approval_status = 'pending';
        $user->save();

        return $user;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'restaurant';
        $slug = $base;

        while (Restaurant::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }
}
