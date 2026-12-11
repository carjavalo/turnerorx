import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope } from 'vue';
import { useAudioQueue } from '@/composables/useAudioQueue';

type Falso = HTMLAudioElement & { terminar: () => void; src: string };

/** Reproductor falso: registra qué se reprodujo y termina cuando la prueba lo indica. */
function fabrica(modo: (src: string) => 'ok' | 'bloqueado' | 'roto' = () => 'ok') {
    const creados: Falso[] = [];
    const crearAudio = (src: string): HTMLAudioElement => {
        const target = new EventTarget();
        const audio = Object.assign(target, {
            src,
            pause: vi.fn(),
            play: () => {
                const m = modo(src);
                if (m === 'bloqueado') {
                    return Promise.reject(new DOMException('sin permiso', 'NotAllowedError'));
                }
                if (m === 'roto') {
                    return Promise.reject(new DOMException('no soportado', 'NotSupportedError'));
                }
                return Promise.resolve();
            },
            terminar: () => target.dispatchEvent(new Event('ended')),
        }) as unknown as Falso;
        creados.push(audio);
        return audio;
    };
    return { creados, crearAudio };
}

describe('useAudioQueue', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('reproduce los clips de cada anuncio en orden y los anuncios uno tras otro', async () => {
        const { creados, crearAudio } = fabrica();
        const cola = useAudioQueue({ crearAudio, pausaMs: 100 });

        cola.encolar({ id: 1, audio: ['a1', 'a2'] });
        cola.encolar({ id: 2, audio: ['b1'] });
        await vi.advanceTimersByTimeAsync(0);
        expect(cola.actual.value?.id).toBe(1);
        expect(creados.map((a) => a.src)).toEqual(['a1']);

        creados[0]!.terminar();
        await vi.advanceTimersByTimeAsync(0);
        expect(creados.map((a) => a.src)).toEqual(['a1', 'a2']);

        creados[1]!.terminar();
        await vi.advanceTimersByTimeAsync(100);
        expect(cola.actual.value?.id).toBe(2);
        expect(creados.map((a) => a.src)).toEqual(['a1', 'a2', 'b1']);
    });

    it('salta un clip dañado y uno que se cuelga', async () => {
        const { creados, crearAudio } = fabrica((src) => (src === 'roto' ? 'roto' : 'ok'));
        const cola = useAudioQueue({ crearAudio, maxClipMs: 1000 });

        cola.encolar({ id: 1, audio: ['roto', 'colgado', 'fin'] });
        await vi.advanceTimersByTimeAsync(0);
        expect(creados.map((a) => a.src)).toEqual(['roto', 'colgado']);

        await vi.advanceTimersByTimeAsync(1000);
        expect(creados.map((a) => a.src)).toEqual(['roto', 'colgado', 'fin']);
    });

    it('si el navegador bloquea el sonido espera a activar() y reintenta el clip', async () => {
        let permitido = false;
        const { creados, crearAudio } = fabrica(() => (permitido ? 'ok' : 'bloqueado'));
        const cola = useAudioQueue({ crearAudio });

        cola.encolar({ id: 1, audio: ['a1'] });
        await vi.advanceTimersByTimeAsync(0);
        expect(cola.bloqueado.value).toBe(true);

        permitido = true;
        cola.activar();
        await vi.advanceTimersByTimeAsync(0);
        expect(cola.bloqueado.value).toBe(false);
        expect(creados.map((a) => a.src)).toEqual(['a1', 'a1']);
    });

    it('descarta los anuncios más viejos si se acumulan', async () => {
        const { creados, crearAudio } = fabrica();
        const cola = useAudioQueue({ crearAudio, maxPendientes: 2, pausaMs: 0 });

        cola.encolar({ id: 1, audio: ['1'] });
        await vi.advanceTimersByTimeAsync(0);
        cola.encolar({ id: 2, audio: ['2'] });
        cola.encolar({ id: 3, audio: ['3'] });
        cola.encolar({ id: 4, audio: ['4'] });

        creados[0]!.terminar();
        await vi.advanceTimersByTimeAsync(0);
        expect(cola.actual.value?.id).toBe(3);
    });
});

describe('useAudioQueue al salir de la TV', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('detener() pausa el clip que suena y descarta lo pendiente', async () => {
        const { creados, crearAudio } = fabrica();
        const cola = useAudioQueue({ crearAudio, pausaMs: 0 });

        cola.encolar({ id: 1, audio: ['a1', 'a2'] });
        cola.encolar({ id: 2, audio: ['b1'] });
        await vi.advanceTimersByTimeAsync(0);
        cola.detener();
        await vi.advanceTimersByTimeAsync(10_000);

        expect(creados.map((a) => a.src)).toEqual(['a1']);
        // eslint-disable-next-line @typescript-eslint/unbound-method -- es un vi.fn()
        expect(creados[0]!.pause).toHaveBeenCalled();
        expect(cola.actual.value).toBeNull();

        // Sigue sirviendo para anuncios nuevos.
        cola.encolar({ id: 3, audio: ['c1'] });
        await vi.advanceTimersByTimeAsync(0);
        expect(creados.map((a) => a.src)).toEqual(['a1', 'c1']);
    });

    it('al desmontar o cerrar la página se calla y no reintenta un clip bloqueado', async () => {
        const { creados, crearAudio } = fabrica(() => 'bloqueado');
        const scope = effectScope();
        const cola = scope.run(() => useAudioQueue({ crearAudio }))!;

        cola.encolar({ id: 1, audio: ['a1', 'a2'] });
        await vi.advanceTimersByTimeAsync(0);
        scope.stop();
        await vi.advanceTimersByTimeAsync(10_000);
        expect(creados.map((a) => a.src)).toEqual(['a1']);

        const otra = useAudioQueue({ crearAudio: fabrica().crearAudio });
        otra.encolar({ id: 2, audio: ['x'] });
        await vi.advanceTimersByTimeAsync(0);
        window.dispatchEvent(new Event('pagehide'));
        expect(otra.actual.value).toBeNull();
    });
});
