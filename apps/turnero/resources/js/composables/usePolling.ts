import { getCurrentScope, onScopeDispose, readonly, ref, shallowRef, type Ref } from 'vue';
import type { ResultadoApi } from '@/types/api';

/**
 * Consulta periódica de un endpoint JSON (F2-05): TV, seguimiento móvil y cola del asesor.
 *
 * - Una consulta a la vez: la siguiente se programa cuando termina la anterior (nunca se solapan).
 * - Con la pestaña oculta se pausa y, al volver, consulta de inmediato.
 * - Ante errores espera cada vez más (×2, hasta `maxEsperaMs`) y vuelve al intervalo al recuperarse.
 * - Se detiene sola al desmontar el componente.
 *
 * Los endpoints de polling usan el middleware `sesion.unica:polling`, que no renueva la
 * actividad: el polling no mantiene viva una sesión abandonada (F0-04).
 */

export interface OpcionesPolling {
    /** Milisegundos entre consultas exitosas. */
    intervaloMs: number;
    /** Tope de espera tras errores seguidos. Por defecto 60 s. */
    maxEsperaMs?: number;
    /** Consultar al empezar, sin esperar el primer intervalo. Por defecto true. */
    inmediato?: boolean;
    /** Pausar mientras la pestaña está oculta. Por defecto true; la TV puede pasar false. */
    pausarOculto?: boolean;
}

export interface Polling<T> {
    datos: Readonly<Ref<T | null>>;
    error: Readonly<Ref<{ code: string; message: string } | null>>;
    cargando: Readonly<Ref<boolean>>;
    activo: Readonly<Ref<boolean>>;
    ultimaActualizacion: Readonly<Ref<Date | null>>;
    erroresSeguidos: Readonly<Ref<number>>;
    iniciar: () => void;
    detener: () => void;
    refrescar: () => Promise<void>;
}

export function usePolling<T>(consultar: (signal: AbortSignal) => Promise<ResultadoApi<T>>, opciones: OpcionesPolling): Polling<T> {
    const maxEspera = opciones.maxEsperaMs ?? 60_000;
    const pausarOculto = opciones.pausarOculto ?? true;

    const datos = shallowRef<T | null>(null);
    const error = ref<{ code: string; message: string } | null>(null);
    const cargando = ref(false);
    const activo = ref(false);
    const ultimaActualizacion = ref<Date | null>(null);
    const erroresSeguidos = ref(0);

    let temporizador: ReturnType<typeof setTimeout> | null = null;
    let controlador: AbortController | null = null;
    let enCurso: Promise<void> | null = null;

    const oculto = (): boolean => pausarOculto && typeof document !== 'undefined' && document.visibilityState === 'hidden';

    function limpiarTemporizador(): void {
        if (temporizador !== null) {
            clearTimeout(temporizador);
            temporizador = null;
        }
    }

    function esperaActual(): number {
        if (erroresSeguidos.value === 0) {
            return opciones.intervaloMs;
        }

        return Math.min(opciones.intervaloMs * 2 ** erroresSeguidos.value, maxEspera);
    }

    function programar(): void {
        limpiarTemporizador();
        if (!activo.value || oculto()) {
            return;
        }
        temporizador = setTimeout(() => void ejecutar(), esperaActual());
    }

    async function ejecutar(): Promise<void> {
        if (enCurso !== null) {
            return enCurso;
        }

        limpiarTemporizador();
        const actual = new AbortController();
        controlador = actual;
        cargando.value = true;

        enCurso = (async () => {
            try {
                const resultado = await consultar(actual.signal);

                if (resultado.ok) {
                    datos.value = resultado.data;
                    error.value = null;
                    erroresSeguidos.value = 0;
                    ultimaActualizacion.value = new Date();
                } else {
                    error.value = { code: resultado.code, message: resultado.message };
                    erroresSeguidos.value++;
                }
            } catch {
                // Solo llega aquí si se canceló (detener): no cuenta como error.
            } finally {
                cargando.value = false;
                controlador = null;
                enCurso = null;
                programar();
            }
        })();

        return enCurso;
    }

    function alCambiarVisibilidad(): void {
        if (!activo.value) {
            return;
        }
        if (oculto()) {
            limpiarTemporizador();
        } else if (enCurso === null) {
            void ejecutar();
        }
    }

    function iniciar(): void {
        if (activo.value) {
            return;
        }
        activo.value = true;
        document.addEventListener('visibilitychange', alCambiarVisibilidad);

        if (opciones.inmediato ?? true) {
            if (!oculto()) {
                void ejecutar();
            }
        } else {
            programar();
        }
    }

    function detener(): void {
        activo.value = false;
        limpiarTemporizador();
        controlador?.abort();
        document.removeEventListener('visibilitychange', alCambiarVisibilidad);
    }

    if (getCurrentScope()) {
        onScopeDispose(detener);
    }

    iniciar();

    return {
        datos: readonly(datos) as Readonly<Ref<T | null>>,
        error: readonly(error),
        cargando: readonly(cargando),
        activo: readonly(activo),
        ultimaActualizacion: readonly(ultimaActualizacion),
        erroresSeguidos: readonly(erroresSeguidos),
        iniciar,
        detener,
        refrescar: ejecutar,
    };
}
