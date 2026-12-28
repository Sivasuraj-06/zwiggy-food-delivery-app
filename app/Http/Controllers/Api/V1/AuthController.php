<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RefreshRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->safe()->only(['name', 'email', 'phone', 'password']));

        return response()->json([
            'data' => new UserResource($user),
            'message' => 'Registered. Please check your email to verify your address.',
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $tokens = $this->auth->login($request->validated('email'), $request->validated('password'), $request, $request->validated('portal'));
        $user = User::where('email', $request->validated('email'))->firstOrFail();

        return response()->json(['data' => $tokens + ['user' => new UserResource($user)]]);
    }

    public function refresh(RefreshRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->auth->refresh($request->validated('refresh_token'), $request)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->validate(['refresh_token' => ['nullable', 'string']]);
        $this->auth->logout($request->user(), $request->input('refresh_token'));

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => new UserResource($request->user())]);
    }

    /** Name and phone only. The email is the login and the verified identity, so it is not editable here. */
    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^[6-9]\d{9}$/'],
        ]);

        $user = $request->user();
        $user->forceFill(['name' => trim($data['name']), 'phone' => $data['phone'] ?? null])->save();

        return response()->json(['data' => new UserResource($user->refresh())]);
    }

    /** Needs the current password. Every session is signed out afterwards, this one included. */
    public function changePassword(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers(), 'different:current_password'],
        ]);

        $user = $request->user();
        if (! \Illuminate\Support\Facades\Hash::check($data['current_password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['current_password' => ['The current password is not correct.']]);
        }

        $user->forceFill(['password' => \Illuminate\Support\Facades\Hash::make($data['password'])])->save();
        $auth->revokeEverything($user->id);

        return response()->json(['data' => ['changed' => true]]);
    }

    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        $this->markVerified($id, $hash);

        return response()->json(['message' => 'Email verified.']);
    }

    /** The link people receive by email: verify, then land on the app's "verified" page. */
    public function verifyEmailInBrowser(Request $request, int $id, string $hash): \Illuminate\Http\RedirectResponse
    {
        $this->markVerified($id, $hash);

        return redirect()->to(rtrim((string) config('app.url'), '/').'/#/verified');
    }

    private function markVerified(int $id, string $hash): void
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            throw ApiException::forbidden('INVALID_VERIFICATION_LINK', 'Verification link is invalid.');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

    }

    public function resendVerification(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'If your email is unverified, a new link has been sent.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($data);

        // Same answer whether or not the account exists: no user enumeration.
        return response()->json(['message' => 'If that email is registered, a reset link has been sent.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::reset(
            $data,
            function (User $user, string $password) {
                $user->forceFill(['password' => $password])->save();
                $this->auth->revokeEverything($user->id);   // a reset kills all existing sessions
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ApiException::unprocessable('INVALID_RESET_TOKEN', 'This password reset link is invalid or expired.');
        }

        return response()->json(['message' => 'Password has been reset. Please log in.']);
    }
}
