<?php

namespace App\Shared\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contrato JSON único de TURNERORX (ADR-02, P-05):
 *
 *   éxito: { "success": true,  "data": ..., "message": "..." }
 *   error: { "success": false, "data": null, "message": "...", "code": "...", "errors": {...} }
 *
 * "code" identifica el error para el frontend (p. ej. "session_active") y
 * "errors" solo aparece en errores de validación.
 */
final class ApiResponse
{
    /**
     * ¿Responder con este contrato JSON? Sí para clientes de API (fetch, polling);
     * no para las visitas de Inertia, que también son XHR pero esperan una página.
     */
    public static function esperada(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }

    public static function success(mixed $data = null, string $message = '', int $status = 200): JsonResponse
    {
        return new JsonResponse([
            'success' => true,
            'data' => $data,
            'message' => $message,
        ], $status);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function error(string $message, int $status, string $code, array $errors = []): JsonResponse
    {
        $body = [
            'success' => false,
            'data' => null,
            'message' => $message,
            'code' => $code,
        ];

        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status);
    }
}
