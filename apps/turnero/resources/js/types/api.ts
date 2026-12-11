/**
 * Contrato JSON de TURNERORX (F1-03, ADR-02). Espejo de App\Shared\Http\ApiResponse
 * y de los códigos de App\Http\Exceptions\ApiExceptionRenderer.
 */

/** Códigos estables que envía el backend en `code`. */
export type CodigoError =
    | 'validation_failed'
    | 'bad_request'
    | 'unauthenticated'
    | 'forbidden'
    | 'not_found'
    | 'method_not_allowed'
    | 'session_expired'
    | 'session_active'
    | 'session_replaced'
    | 'session_timeout'
    | 'too_many_requests'
    | 'service_unavailable'
    | 'server_error'
    | 'http_error';

/** Códigos que solo genera el cliente (no hubo respuesta JSON del servidor). */
export type CodigoCliente = 'network_error' | 'timeout' | 'invalid_response';

export interface RespuestaExito<T> {
    success: true;
    data: T;
    message: string;
}

export interface RespuestaError {
    success: false;
    data: null;
    message: string;
    code: CodigoError | (string & {});
    errors?: Record<string, string[]>;
}

/** Resultado normalizado que devuelve el cliente: nunca lanza por errores HTTP. */
export type ResultadoApi<T> =
    | { ok: true; status: number; data: T; message: string }
    | {
          ok: false;
          status: number;
          code: CodigoError | CodigoCliente | (string & {});
          message: string;
          errors: Record<string, string[]>;
      };

/** Códigos con los que la sesión ya no sirve y hay que volver al login. */
export const CODIGOS_SIN_SESION: readonly string[] = ['unauthenticated', 'session_replaced', 'session_timeout'];
