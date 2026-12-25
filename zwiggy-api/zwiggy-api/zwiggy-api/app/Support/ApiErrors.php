<?php

namespace App\Support;

use App\Exceptions\ApiException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Maps exceptions to a single envelope:
 *   { "error": { "code": "...", "message": "...", "details": {...}, "request_id": "..." } }
 */
final class ApiErrors
{
    public static function render(Throwable $e): ?JsonResponse
    {
        if ($e instanceof ApiException) {
            return self::json($e->status, $e->errorCode, $e->getMessage(), $e->details);
        }

        if ($e instanceof ValidationException) {
            return self::json(422, 'VALIDATION_FAILED', 'The given data was invalid.', $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return self::json(401, 'UNAUTHENTICATED', 'Authentication required.');
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            [$code, $message] = match ($status) {
                401 => ['UNAUTHENTICATED', 'Authentication required.'],
                403 => ['FORBIDDEN', 'You are not allowed to perform this action.'],
                404 => ['NOT_FOUND', 'Resource not found.'],
                405 => ['METHOD_NOT_ALLOWED', 'Method not allowed.'],
                429 => ['TOO_MANY_REQUESTS', 'Too many requests. Please slow down.'],
                default => ['HTTP_ERROR', $e->getMessage() ?: (Response::$statusTexts[$status] ?? 'Error')],
            };

            return self::json($status, $code, $message, [], $e->getHeaders());
        }

        if ($e instanceof RequestExceptionInterface) {
            return self::json(400, 'BAD_REQUEST', 'Malformed request.');
        }

        // Unexpected errors: hide internals in production, let Laravel's debug page show them locally.
        if (! config('app.debug')) {
            return self::json(500, 'SERVER_ERROR', 'Something went wrong on our side.');
        }

        return null;
    }

    /** @param array<string, mixed> $details */
    private static function json(int $status, string $code, string $message, array $details = [], array $headers = []): JsonResponse
    {
        $error = [
            'code' => $code,
            'message' => $message,
            'request_id' => request()->attributes->get('request_id'),
        ];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return response()->json(['error' => $error], $status, $headers);
    }
}
