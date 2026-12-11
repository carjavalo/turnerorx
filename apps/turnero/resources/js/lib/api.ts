import { CODIGOS_SIN_SESION, type ResultadoApi } from '@/types/api';

/**
 * Cliente HTTP para los endpoints JSON (F2-04): polling de TV, móvil y asesor, kiosko y
 * acciones del asesor. Las páginas y formularios siguen usando Inertia (router/useForm).
 *
 * - Nunca lanza por errores HTTP o de red: devuelve un ResultadoApi que se revisa con `ok`.
 * - Envía el token CSRF desde la cookie XSRF-TOKEN, como espera Laravel (F1-04).
 * - Si la sesión se cerró (401), avisa al manejador `alPerderSesion` (por defecto, ir al login).
 */

export interface OpcionesPeticion {
    /** Milisegundos antes de abortar. Por defecto 15 s. */
    timeoutMs?: number;
    /** Para cancelar desde fuera (p. ej. al desmontar). */
    signal?: AbortSignal;
    /** No llamar a `alPerderSesion` en un 401 (pantallas públicas como la TV). */
    ignorarSesion?: boolean;
}

type Metodo = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

const TIMEOUT_POR_DEFECTO = 15_000;

let alPerderSesion: (mensaje: string) => void = () => {
    window.location.assign('/login');
};

/** Cambia qué hacer cuando el servidor dice que la sesión ya no es válida. */
export function configurarPerdidaDeSesion(manejador: (mensaje: string) => void): void {
    alPerderSesion = manejador;
}

function leerCookie(nombre: string): string | null {
    const par = document.cookie.split('; ').find((c) => c.startsWith(`${nombre}=`));

    return par === undefined ? null : decodeURIComponent(par.slice(nombre.length + 1));
}

function errorCliente<T>(code: 'network_error' | 'timeout' | 'invalid_response', message: string, status = 0): ResultadoApi<T> {
    return { ok: false, status, code, message, errors: {} };
}

function esObjeto(valor: unknown): valor is Record<string, unknown> {
    return typeof valor === 'object' && valor !== null;
}

async function peticion<T>(metodo: Metodo, url: string, cuerpo: unknown, opciones: OpcionesPeticion): Promise<ResultadoApi<T>> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (cuerpo !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const xsrf = leerCookie('XSRF-TOKEN');
    if (xsrf !== null && metodo !== 'GET') {
        headers['X-XSRF-TOKEN'] = xsrf;
    }

    const limite = AbortSignal.timeout(opciones.timeoutMs ?? TIMEOUT_POR_DEFECTO);
    const signal = opciones.signal ? AbortSignal.any([opciones.signal, limite]) : limite;

    let respuesta: Response;
    try {
        respuesta = await fetch(url, {
            method: metodo,
            headers,
            body: cuerpo === undefined ? undefined : JSON.stringify(cuerpo),
            credentials: 'same-origin',
            signal,
        });
    } catch (e) {
        if (limite.aborted) {
            return errorCliente('timeout', 'El servidor tardó demasiado en responder.');
        }
        if (opciones.signal?.aborted) {
            throw e; // Cancelación pedida por quien llamó: no es un error que mostrar.
        }

        return errorCliente('network_error', 'Sin conexión con el servidor.');
    }

    let json: unknown;
    try {
        json = await respuesta.json();
    } catch {
        return errorCliente('invalid_response', 'Respuesta inesperada del servidor.', respuesta.status);
    }

    if (!esObjeto(json) || typeof json.success !== 'boolean') {
        return errorCliente('invalid_response', 'Respuesta inesperada del servidor.', respuesta.status);
    }

    const message = typeof json.message === 'string' ? json.message : '';

    if (json.success) {
        return { ok: true, status: respuesta.status, data: json.data as T, message };
    }

    const code = typeof json.code === 'string' ? json.code : 'http_error';
    const errors = esObjeto(json.errors) ? (json.errors as Record<string, string[]>) : {};

    if (respuesta.status === 401 && CODIGOS_SIN_SESION.includes(code) && !opciones.ignorarSesion) {
        alPerderSesion(message);
    }

    return { ok: false, status: respuesta.status, code, message, errors };
}

export const api = {
    get: <T>(url: string, opciones: OpcionesPeticion = {}) => peticion<T>('GET', url, undefined, opciones),
    post: <T>(url: string, cuerpo?: unknown, opciones: OpcionesPeticion = {}) => peticion<T>('POST', url, cuerpo ?? {}, opciones),
    put: <T>(url: string, cuerpo?: unknown, opciones: OpcionesPeticion = {}) => peticion<T>('PUT', url, cuerpo ?? {}, opciones),
    patch: <T>(url: string, cuerpo?: unknown, opciones: OpcionesPeticion = {}) => peticion<T>('PATCH', url, cuerpo ?? {}, opciones),
    delete: <T>(url: string, opciones: OpcionesPeticion = {}) => peticion<T>('DELETE', url, undefined, opciones),
};
