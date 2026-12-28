<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerifiedEmail
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (config('zwiggy.require_verified_email') && $user && ! $user->hasVerifiedEmail()) {
            throw ApiException::forbidden('EMAIL_NOT_VERIFIED', 'Please verify your email address first.');
        }

        return $next($request);
    }
}
