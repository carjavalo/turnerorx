import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { api, configurarPerdidaDeSesion } from '@/lib/api';

function responder(status: number, cuerpo: unknown): void {
    vi.stubGlobal(
        'fetch',
        vi.fn(() => Promise.resolve(new Response(typeof cuerpo === 'string' ? cuerpo : JSON.stringify(cuerpo), { status }))),
    );
}

describe('cliente api', () => {
    beforeEach(() => {
        document.cookie = 'XSRF-TOKEN=token%3Dcon%3Dsignos; path=/';
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        configurarPerdidaDeSesion(() => undefined);
    });

    it('devuelve los datos de una respuesta exitosa del contrato', async () => {
        responder(200, { success: true, data: { turno: 'C-024' }, message: 'ok' });

        const r = await api.get<{ turno: string }>('/api/tv');

        expect(r).toEqual({ ok: true, status: 200, data: { turno: 'C-024' }, message: 'ok' });
    });

    it('normaliza un error de validación con sus campos', async () => {
        responder(422, {
            success: false,
            data: null,
            message: 'Datos inválidos.',
            code: 'validation_failed',
            errors: { servicio_id: ['Seleccione un servicio.'] },
        });

        const r = await api.post('/api/turnos', { servicio_id: null });

        expect(r.ok).toBe(false);
        if (!r.ok) {
            expect(r.status).toBe(422);
            expect(r.code).toBe('validation_failed');
            expect(r.errors.servicio_id).toEqual(['Seleccione un servicio.']);
        }
    });

    it('envía JSON, pide JSON y manda el token CSRF decodificado solo en escrituras', async () => {
        responder(200, { success: true, data: null, message: '' });
        const fetchMock = vi.mocked(fetch);

        await api.post('/api/turnos', { servicio_id: 3 });
        await api.get('/api/tv');

        const [, post] = fetchMock.mock.calls[0]!;
        const [, get] = fetchMock.mock.calls[1]!;
        const cabecerasPost = post!.headers as Record<string, string>;

        expect(post!.method).toBe('POST');
        expect(post!.body).toBe('{"servicio_id":3}');
        expect(post!.credentials).toBe('same-origin');
        expect(cabecerasPost.Accept).toBe('application/json');
        expect(cabecerasPost['Content-Type']).toBe('application/json');
        expect(cabecerasPost['X-XSRF-TOKEN']).toBe('token=con=signos');
        expect((get!.headers as Record<string, string>)['X-XSRF-TOKEN']).toBeUndefined();
    });

    it('avisa la pérdida de sesión en un 401 de sesión, salvo que se ignore', async () => {
        const perdida = vi.fn();
        configurarPerdidaDeSesion(perdida);
        responder(401, { success: false, data: null, message: 'Su sesión expiró por inactividad.', code: 'session_timeout' });

        await api.get('/api/cola');
        await api.get('/api/tv', { ignorarSesion: true });

        expect(perdida).toHaveBeenCalledTimes(1);
        expect(perdida).toHaveBeenCalledWith('Su sesión expiró por inactividad.');
    });

    it('un 409 de regla de negocio no cierra la sesión', async () => {
        const perdida = vi.fn();
        configurarPerdidaDeSesion(perdida);
        responder(409, { success: false, data: null, message: 'Ya fue llamado.', code: 'turno_ya_llamado' });

        const r = await api.post('/api/llamar');

        expect(r.ok).toBe(false);
        expect(perdida).not.toHaveBeenCalled();
    });

    it('sin conexión devuelve network_error en lugar de lanzar', async () => {
        vi.stubGlobal('fetch', vi.fn(() => Promise.reject(new TypeError('Failed to fetch'))));

        const r = await api.get('/api/tv');

        expect(r).toMatchObject({ ok: false, status: 0, code: 'network_error' });
    });

    it('una respuesta que no es el contrato (HTML de error) devuelve invalid_response', async () => {
        responder(502, '<html>Bad gateway</html>');

        const r = await api.get('/api/tv');

        expect(r).toMatchObject({ ok: false, status: 502, code: 'invalid_response' });
    });

    it('el tiempo límite devuelve timeout', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(
                (_url: string, init: RequestInit) =>
                    new Promise((_resolve, reject) => {
                        init.signal!.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
                    }),
            ),
        );

        const r = await api.get('/api/tv', { timeoutMs: 20 });

        expect(r).toMatchObject({ ok: false, code: 'timeout' });
    });

    it('una cancelación pedida por quien llama se propaga', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(
                (_url: string, init: RequestInit) =>
                    new Promise((_resolve, reject) => {
                        init.signal!.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
                    }),
            ),
        );
        const controlador = new AbortController();

        const promesa = api.get('/api/tv', { signal: controlador.signal });
        controlador.abort();

        await expect(promesa).rejects.toThrow();
    });
});
