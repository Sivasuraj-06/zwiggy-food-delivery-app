<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Short-lived Sanctum access tokens + rotating opaque refresh tokens.
 * Refresh tokens are stored hashed, single-use, and reuse of a spent token revokes every session of that user.
 */
class AuthService
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    /** Login page => the only role it admits. */
    private const PORTALS = [
        'customer' => Role::Customer,
        'restaurant' => Role::Owner,
        'delivery' => Role::Delivery,
        'admin' => Role::Admin,
    ];

    public function register(array $data): User
    {
        $user = new User($data);
        $user->role = Role::Customer;      // self-registration can only ever create customers
        $user->save();

        $user->sendEmailVerificationNotification();

        return $user;
    }

    /** @return array<string, mixed> */
    public function login(string $email, string $password, Request $request, ?string $portal = null): array
    {
        $key = 'login:'.Str::lower($email).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            throw new ApiException(429, 'TOO_MANY_ATTEMPTS', "Too many login attempts. Try again in {$seconds} seconds.");
        }

        $user = User::where('email', $email)->first();

        // Always run a hash comparison so response time doesn't reveal whether the email exists.
        $hash = $user?->password ?? Hash::make('dummy-password-for-timing');
        $valid = Hash::check($password, $hash) && $user !== null && $user->is_active;

        // Each login page only admits its own kind of account. A wrong-portal attempt fails exactly like a wrong password.
        if ($valid && $portal !== null && $user->role !== self::PORTALS[$portal]) {
            $valid = false;
        }

        if (! $valid) {
            RateLimiter::hit($key, 300);
            Log::warning('auth.login_failed', ['email_hash' => sha1(Str::lower($email)), 'ip' => $request->ip()]);

            // Same message for unknown user / wrong password / disabled account: no user enumeration.
            throw new ApiException(401, 'INVALID_CREDENTIALS', 'Invalid email or password.');
        }

        RateLimiter::clear($key);

        // Only someone who proved the password learns their application status.
        if ($user->approval_status === 'pending') {
            throw new ApiException(403, 'ACCOUNT_PENDING', 'Your application is under review. We will email you as soon as it is approved.');
        }
        if ($user->approval_status === 'rejected') {
            throw new ApiException(403, 'ACCOUNT_REJECTED', 'Your application was not approved. Reply to our email if you think this is a mistake.');
        }

        return $this->issueTokens($user, $request);
    }

    /** @return array<string, mixed> */
    public function refresh(string $plainRefreshToken, Request $request): array
    {
        $hash = hash('sha256', $plainRefreshToken);

        $result = DB::transaction(function () use ($hash, $request) {
            $token = RefreshToken::where('token_hash', $hash)->lockForUpdate()->first();

            if (! $token || $token->expires_at->isPast()) {
                return null;
            }

            if ($token->used_at !== null || $token->revoked_at !== null) {
                // A rotated/revoked token came back: assume it was stolen. Kill every session for the user.
                $this->revokeEverything($token->user_id);
                Log::warning('auth.refresh_token_reuse', ['user_id' => $token->user_id]);

                return false;
            }

            $user = User::find($token->user_id);
            if (! $user || ! $user->is_active || $user->approval_status !== 'approved') {
                return null;
            }

            $token->update(['used_at' => now()]);

            return $this->issueTokens($user, $request);
        });

        if (! is_array($result)) {
            throw new ApiException(401, 'INVALID_REFRESH_TOKEN', 'Refresh token is invalid or expired.');
        }

        return $result;
    }

    public function logout(User $user, ?string $plainRefreshToken = null): void
    {
        $current = $user->currentAccessToken();
        if ($current instanceof PersonalAccessToken) {
            $current->delete();
        }

        if ($plainRefreshToken) {
            RefreshToken::where('user_id', $user->id)
                ->where('token_hash', hash('sha256', $plainRefreshToken))
                ->update(['revoked_at' => now()]);
        }
    }

    public function revokeEverything(int $userId): void
    {
        RefreshToken::where('user_id', $userId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        PersonalAccessToken::where('tokenable_type', User::class)->where('tokenable_id', $userId)->delete();
    }

    /** @return array<string, mixed> */
    private function issueTokens(User $user, Request $request): array
    {
        $minutes = (int) config('zwiggy.access_token_minutes');
        $access = $user->createToken('access', ['*'], now()->addMinutes($minutes))->plainTextToken;

        $refresh = Str::random(64);
        RefreshToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $refresh),
            'expires_at' => now()->addDays((int) config('zwiggy.refresh_token_days')),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'ip' => $request->ip(),
        ]);

        return [
            'token_type' => 'Bearer',
            'access_token' => $access,
            'expires_in' => $minutes * 60,
            'refresh_token' => $refresh,
        ];
    }
}
