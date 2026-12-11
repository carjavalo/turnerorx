<?php

namespace App\Http\Exceptions;

use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Http\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Convierte cualquier excepción en el contrato JSON de ApiResponse para las
 * peticiones que esperan JSON (kiosko, estación del asesor, TV, móvil).
 * Las peticiones de Inertia y las páginas normales siguen el flujo de Laravel.
 */
final class ApiExceptionRenderer
{
    /** @var array<int, array{0: string, 1: string}> */
    private const HTTP_ERRORS = [
        400 => ['bad_request', 'La solicitud no es válida.'],
        401 => ['unauthenticated', 'Sesión no iniciada o expirada.'],
        403 => ['forbidden', 'No tiene permiso para esta acción.'],
        404 => ['not_found', 'Recurso no encontrado.'],
        405 => ['method_not_allowed', 'Método no permitido.'],
        419 => ['session_expired', 'La sesión expiró. Recargue la página.'],
        429 => ['too_many_requests', 'Demasiadas solicitudes. Intente de nuevo en un momento.'],
        503 => ['service_unavailable', 'El servicio no está disponible. Intente de nuevo en un momento.'],
    ];

    public function __construct(private readonly bool $debug) {}

    public static function shouldRender(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }

    public function render(Throwable $e): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return ApiResponse::error('Los datos enviados no son válidos.', 422, 'validation_failed', $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return $this->http(401);
        }

        if ($e instanceof BusinessRuleException) {
            return ApiResponse::error($e->getMessage(), $e->status, $e->errorCode);
        }

        if ($e instanceof HttpExceptionInterface) {
            return $this->http($e->getStatusCode());
        }

        $response = ApiResponse::error('Error interno del servidor.', 500, 'server_error');

        if ($this->debug) {
            $data = $response->getData(true);
            $data['debug'] = ['exception' => $e::class, 'message' => $e->getMessage()];
            $response->setData($data);
        }

        return $response;
    }

    public function http(int $status): JsonResponse
    {
        [$code, $message] = self::HTTP_ERRORS[$status] ?? ['http_error', 'No se pudo completar la solicitud.'];

        return ApiResponse::error($message, $status, $code);
    }
}
