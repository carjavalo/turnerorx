import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope } from 'vue';
import { usePolling } from '@/composables/usePolling';
import type { ResultadoApi } from '@/types/api';

const exito = (n: number): ResultadoApi<number> => ({ ok: true, status: 200, data: n, message: '' });
const fallo: ResultadoApi<number> = { ok: false, status: 503, code: 'service_unavailable', message: 'No disponible', errors: {} };

function fijarVisibilidad(estado: 'visible' | 'hidden'): void {
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => estado });
    document.dispatchEvent(new Event('visibilitychange'));
}

describe('usePolling', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        fijarVisibilidad('visible');
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('consulta de inmediato y luego cada intervalo', async () => {
        let n = 0;
        const consultar = vi.fn(() => Promise.resolve(exito(++n)));
        const scope = effectScope();
        const p = scope.run(() => usePolling(consultar, { intervaloMs: 2000 }))!;

        await vi.advanceTimersByTimeAsync(0);
        expect(consultar).toHaveBeenCalledTimes(1);
        expect(p.datos.value).toBe(1);

        await vi.advanceTimersByTimeAsync(2000);
        expect(consultar).toHaveBeenCalledTimes(2);
        expect(p.datos.value).toBe(2);
        expect(p.ultimaActualizacion.value).toBeInstanceOf(Date);

        scope.stop();
    });

    it('nunca solapa consultas: espera a que termine la anterior', async () => {
        let resolver: (r: ResultadoApi<number>) => void = () => undefined;
        const consultar = vi.fn(() => new Promise<ResultadoApi<number>>((r) => (resolver = r)));
        const scope = effectScope();
        scope.run(() => usePolling(consultar, { intervaloMs: 1000 }));

        await vi.advanceTimersByTimeAsync(5000);
        expect(consultar).toHaveBeenCalledTimes(1);

        resolver(exito(1));
        await vi.advanceTimersByTimeAsync(1000);
        expect(consultar).toHaveBeenCalledTimes(2);

        scope.stop();
    });

    it('ante errores espera el doble cada vez, con tope, y vuelve al intervalo al recuperarse', async () => {
        const respuestas = [fallo, fallo, fallo, exito(7), exito(8)];
        const consultar = vi.fn(() => Promise.resolve(respuestas.shift() ?? exito(9)));
        const scope = effectScope();
        const p = scope.run(() => usePolling(consultar, { intervaloMs: 1000, maxEsperaMs: 3000 }))!;

        await vi.advanceTimersByTimeAsync(0); // 1.ª: falla → espera 2 s
        expect(p.error.value?.code).toBe('service_unavailable');
        expect(p.erroresSeguidos.value).toBe(1);

        await vi.advanceTimersByTimeAsync(1999);
        expect(consultar).toHaveBeenCalledTimes(1);
        await vi.advanceTimersByTimeAsync(1); // 2.ª: falla → espera min(4 s, 3 s)
        expect(consultar).toHaveBeenCalledTimes(2);

        await vi.advanceTimersByTimeAsync(3000); // 3.ª: falla → espera 3 s (tope)
        await vi.advanceTimersByTimeAsync(3000); // 4.ª: éxito → vuelve a 1 s
        expect(consultar).toHaveBeenCalledTimes(4);
        expect(p.datos.value).toBe(7);
        expect(p.error.value).toBeNull();
        expect(p.erroresSeguidos.value).toBe(0);

        await vi.advanceTimersByTimeAsync(1000);
        expect(consultar).toHaveBeenCalledTimes(5);

        scope.stop();
    });

    it('se pausa con la pestaña oculta y consulta al volver', async () => {
        const consultar = vi.fn(() => Promise.resolve(exito(1)));
        const scope = effectScope();
        scope.run(() => usePolling(consultar, { intervaloMs: 1000 }));
        await vi.advanceTimersByTimeAsync(0);

        fijarVisibilidad('hidden');
        await vi.advanceTimersByTimeAsync(10_000);
        expect(consultar).toHaveBeenCalledTimes(1);

        fijarVisibilidad('visible');
        await vi.advanceTimersByTimeAsync(0);
        expect(consultar).toHaveBeenCalledTimes(2);

        scope.stop();
    });

    it('la TV puede seguir consultando oculta (pausarOculto: false)', async () => {
        const consultar = vi.fn(() => Promise.resolve(exito(1)));
        const scope = effectScope();
        scope.run(() => usePolling(consultar, { intervaloMs: 1000, pausarOculto: false }));

        fijarVisibilidad('hidden');
        await vi.advanceTimersByTimeAsync(3000);
        expect(consultar).toHaveBeenCalledTimes(4);

        scope.stop();
    });

    it('al desmontar se detiene y cancela la consulta en curso', async () => {
        let senal: AbortSignal | undefined;
        const consultar = vi.fn(
            (signal: AbortSignal) =>
                new Promise<ResultadoApi<number>>((_r, reject) => {
                    senal = signal;
                    signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
                }),
        );
        const scope = effectScope();
        const p = scope.run(() => usePolling(consultar, { intervaloMs: 1000 }))!;
        await vi.advanceTimersByTimeAsync(0);

        scope.stop();
        await vi.advanceTimersByTimeAsync(10_000);

        expect(senal?.aborted).toBe(true);
        expect(p.activo.value).toBe(false);
        expect(p.error.value).toBeNull();
        expect(consultar).toHaveBeenCalledTimes(1);
    });

    it('refrescar consulta ya y reinicia el intervalo', async () => {
        const consultar = vi.fn(() => Promise.resolve(exito(1)));
        const scope = effectScope();
        const p = scope.run(() => usePolling(consultar, { intervaloMs: 5000 }))!;
        await vi.advanceTimersByTimeAsync(3000);

        await p.refrescar();
        expect(consultar).toHaveBeenCalledTimes(2);

        await vi.advanceTimersByTimeAsync(4999);
        expect(consultar).toHaveBeenCalledTimes(2);
        await vi.advanceTimersByTimeAsync(1);
        expect(consultar).toHaveBeenCalledTimes(3);

        scope.stop();
    });
});
