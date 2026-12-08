<?php

namespace App\Support\Api;

use App\Exceptions\HouseUnavailable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Einheitliches Fehlerformat der API: {"error":{"code","message","details"?}}. */
final class ApiErrors
{
    private const CODES = [
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        422 => 'validation_failed',
        429 => 'rate_limited',
        503 => 'service_unavailable',
    ];

    public static function response(int $status, string $code, ?array $details = null, array $headers = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => __('pms.api_error.'.$code)];

        if ($details !== null) {
            $error['details'] = $details;
        }

        return new JsonResponse(['error' => $error], $status, $headers);
    }

    /** Exception-Texte werden nie ausgegeben (APP_DEBUG ist live an). */
    public static function render(Throwable $e): ?JsonResponse
    {
        if ($e instanceof HttpResponseException) {
            return null;
        }

        if ($e instanceof ValidationException) {
            return self::response($e->status, self::codeFor($e->status), $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return self::response(401, self::codeFor(401));
        }

        if ($e instanceof HouseUnavailable) {
            return self::response(503, 'house_unavailable');
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return self::response($status, self::codeFor($status), headers: $e->getHeaders());
        }

        return self::response(500, 'server_error');
    }

    private static function codeFor(int $status): string
    {
        return self::CODES[$status] ?? ($status < 500 ? 'bad_request' : 'server_error');
    }
}
