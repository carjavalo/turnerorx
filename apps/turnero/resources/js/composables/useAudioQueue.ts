import { getCurrentScope, onScopeDispose, readonly, ref, shallowRef } from 'vue';

/**
 * Cola de anuncios de voz de la TV (F4-V02). Cada anuncio es una lista de .mp3 que se
 * reproducen seguidos; los anuncios se reproducen uno tras otro, nunca encima.
 *
 * - Un clip que falla o se cuelga se salta (tope `maxClipMs`): un audio dañado no detiene la cola.
 * - Si el navegador bloquea el sonido hasta que alguien toque la pantalla, queda `bloqueado`
 *   y la cola espera; `activar()` (desde un clic) lo destraba y sigue. En el equipo de la TV,
 *   Chrome con `--autoplay-policy=no-user-gesture-required` evita ese paso.
 * - Si se acumulan demasiados anuncios (la TV estuvo sin red) se descartan los más viejos.
 * - `detener()` calla de inmediato el clip que suena y vacía la cola; se llama sola al
 *   desmontar y cuando la página se cierra o pasa a segundo plano (`pagehide`), para que
 *   nunca siga sonando una TV que ya no está en pantalla.
 */
export interface Anuncio {
    id: number;
    audio: string[];
}

export interface OpcionesAudioQueue {
    /** Pausa entre un anuncio y el siguiente. Por defecto 800 ms. */
    pausaMs?: number;
    /** Tope por clip antes de saltarlo. Por defecto 8 s. */
    maxClipMs?: number;
    /** Anuncios en espera como máximo. Por defecto 10. */
    maxPendientes?: number;
    /** Para pruebas: cómo se crea cada reproductor. */
    crearAudio?: (src: string) => HTMLAudioElement;
}

export function useAudioQueue(opciones: OpcionesAudioQueue = {}) {
    const pausaMs = opciones.pausaMs ?? 800;
    const maxClipMs = opciones.maxClipMs ?? 8000;
    const maxPendientes = opciones.maxPendientes ?? 10;
    const crearAudio = opciones.crearAudio ?? ((src: string) => new Audio(src));

    const pendientes: Anuncio[] = [];
    const actual = shallowRef<Anuncio | null>(null);
    const bloqueado = ref(false);
    let corriendo = false;
    let detenido = false;
    let reanudar: (() => void) | null = null;
    let sonando: HTMLAudioElement | null = null;
    let cortar: (() => void) | null = null;
    // Cada detener() abre una generación nueva: lo que estaba en curso no continúa.
    let generacion = 0;

    function encolar(anuncio: Anuncio): void {
        if (anuncio.audio.length === 0) {
            return;
        }
        pendientes.push(anuncio);
        while (pendientes.length > maxPendientes) {
            pendientes.shift();
        }
        void procesar();
    }

    /** Llamar desde un clic o toque: el navegador permite el sonido desde ahí. */
    function activar(): void {
        bloqueado.value = false;
        reanudar?.();
        reanudar = null;
    }

    /** Calla ya el clip que suena y descarta lo pendiente. La cola sigue usable después. */
    function detener(): void {
        generacion++;
        pendientes.length = 0;
        actual.value = null;
        bloqueado.value = false;
        if (sonando) {
            sonando.pause();
            sonando = null;
        }
        cortar?.();
        reanudar?.();
        reanudar = null;
    }

    async function procesar(): Promise<void> {
        if (corriendo) {
            return;
        }
        corriendo = true;
        while (pendientes.length > 0 && !detenido) {
            const gen = generacion;
            const anuncio = pendientes.shift()!;
            actual.value = anuncio;
            for (const src of anuncio.audio) {
                if (gen !== generacion || detenido) {
                    break;
                }
                await reproducir(src, gen);
            }
            if (gen === generacion) {
                actual.value = null;
                await esperar(pausaMs);
            }
        }
        corriendo = false;
    }

    async function reproducir(src: string, gen: number): Promise<void> {
        const audio = crearAudio(src);
        sonando = audio;
        try {
            await audio.play();
        } catch (e) {
            sonando = null;
            if (e instanceof DOMException && e.name === 'NotAllowedError' && gen === generacion) {
                // Sin permiso de sonido: esperar al toque y reintentar este mismo clip.
                bloqueado.value = true;
                await new Promise<void>((resolve) => (reanudar = resolve));
                return gen === generacion && !detenido ? reproducir(src, gen) : undefined;
            }
            return; // archivo dañado o inexistente: se salta
        }

        if (gen !== generacion || detenido) {
            // Se detuvo mientras arrancaba: no dejarlo sonar.
            audio.pause();
            return;
        }

        await new Promise<void>((resolve) => {
            const fin = (): void => {
                clearTimeout(tope);
                audio.removeEventListener('ended', fin);
                audio.removeEventListener('error', fin);
                cortar = null;
                if (sonando === audio) {
                    sonando = null;
                }
                resolve();
            };
            const tope = setTimeout(() => {
                audio.pause();
                fin();
            }, maxClipMs);
            audio.addEventListener('ended', fin);
            audio.addEventListener('error', fin);
            cortar = fin;
        });
    }

    function esperar(ms: number): Promise<void> {
        return new Promise((resolve) => setTimeout(resolve, ms));
    }

    // Cerrar la pestaña, recargar o salir del sitio: silencio inmediato.
    const alOcultarPagina = (): void => detener();
    window.addEventListener('pagehide', alOcultarPagina);

    if (getCurrentScope()) {
        onScopeDispose(() => {
            detenido = true;
            window.removeEventListener('pagehide', alOcultarPagina);
            detener();
        });
    }

    return { encolar, activar, detener, actual: readonly(actual), bloqueado: readonly(bloqueado) };
}
