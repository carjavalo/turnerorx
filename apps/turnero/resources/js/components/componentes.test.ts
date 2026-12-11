import { afterEach, describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import EstadoTurno, { type Estado } from '@/components/EstadoTurno.vue';
import Modal from '@/components/Modal.vue';
import Tabla from '@/components/Tabla.vue';
import { useNotificaciones } from '@/composables/useNotificaciones';
import { montar } from '@/test/montar';

afterEach(() => {
    document.body.innerHTML = '';
    vi.useRealTimers();
});

describe('Boton', () => {
    it('mientras carga queda deshabilitado y lo anuncia', async () => {
        const { el } = await montar(Boton, { cargando: true }, { default: () => 'Llamar siguiente' });
        const boton = el.querySelector('button')!;

        expect(boton.disabled).toBe(true);
        expect(boton.getAttribute('aria-busy')).toBe('true');
        expect(boton.getAttribute('type')).toBe('button');
        expect(boton.textContent).toContain('Llamar siguiente');
    });

    it('por defecto no es submit, para no enviar formularios por accidente', async () => {
        const { el } = await montar(Boton, {}, { default: () => 'Aceptar' });

        expect(el.querySelector('button')!.type).toBe('button');
        expect(el.querySelector('button')!.hasAttribute('aria-busy')).toBe(false);
    });
});

describe('EstadoTurno', () => {
    const estados: Estado[] = ['pendiente', 'llamado', 'atendiendo', 'atendido', 'aplazado', 'transferido', 'prioritario'];

    it.each(estados)('el estado %s tiene texto y un símbolo oculto al lector de pantalla', async (estado) => {
        const { el } = await montar(EstadoTurno, { estado });
        const simbolo = el.querySelector('[aria-hidden="true"]');

        expect(simbolo?.textContent?.trim()).not.toBe('');
        expect(el.textContent?.replace(simbolo?.textContent ?? '', '').trim().length).toBeGreaterThan(3);
    });
});

describe('Tabla', () => {
    const columnas = [
        { clave: 'codigo', titulo: 'Turno' },
        { clave: 'servicio', titulo: 'Servicio' },
    ];

    it('pinta encabezados con scope y una fila por registro', async () => {
        const { el } = await montar(Tabla, {
            columnas,
            filas: [
                { id: 1, codigo: 'C-024', servicio: 'Laboratorio' },
                { id: 2, codigo: 'P-007', servicio: 'Citas' },
            ],
            claveFila: 'id',
            descripcion: 'Atendidos hoy',
        });

        expect([...el.querySelectorAll('th')].map((th) => th.getAttribute('scope'))).toEqual(['col', 'col']);
        expect(el.querySelector('caption')?.textContent).toBe('Atendidos hoy');
        expect(el.querySelectorAll('tbody tr')).toHaveLength(2);
        expect(el.querySelector('tbody')?.textContent).toContain('P-007');
    });

    it('sin filas muestra el texto vacío en toda la fila', async () => {
        const { el } = await montar(Tabla, { columnas, filas: [], claveFila: 'id', descripcion: 'x', textoVacio: 'Sin turnos hoy.' });
        const celda = el.querySelector('tbody td')!;

        expect(celda.getAttribute('colspan')).toBe('2');
        expect(celda.textContent?.trim()).toBe('Sin turnos hoy.');
    });
});

describe('Modal', () => {
    it('abre el dialog nativo con su título y se cierra con Esc', async () => {
        const abierto = ref(true);
        const { el } = await montar(Modal, {
            modelValue: abierto.value,
            'onUpdate:modelValue': (v: boolean) => (abierto.value = v),
            titulo: 'Transferir turno',
        });
        await nextTick();
        const dialogo = el.querySelector('dialog')!;

        expect(dialogo.open).toBe(true);
        expect(document.getElementById(dialogo.getAttribute('aria-labelledby')!)?.textContent).toBe('Transferir turno');

        dialogo.dispatchEvent(new Event('cancel', { cancelable: true }));
        expect(abierto.value).toBe(false);
    });
});

describe('useNotificaciones', () => {
    it('muestra como máximo 3 y cada una se va sola', () => {
        vi.useFakeTimers();
        const { notificaciones, notificar, error } = useNotificaciones();

        notificar('uno');
        notificar('dos');
        notificar('tres');
        notificar('cuatro');
        expect(notificaciones.value.map((n) => n.texto)).toEqual(['dos', 'tres', 'cuatro']);

        error('falló');
        vi.advanceTimersByTime(4000);
        expect(notificaciones.value.map((n) => n.texto)).toEqual(['falló']);

        vi.advanceTimersByTime(2000);
        expect(notificaciones.value).toHaveLength(0);
    });
});
