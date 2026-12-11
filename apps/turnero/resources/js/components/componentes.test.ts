import { afterEach, describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import EstadoTurno, { type Estado } from '@/components/EstadoTurno.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import PanelLlamado from '@/components/PanelLlamado.vue';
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

    it('va en relieve por defecto; fantasma y relieve=false van planos', async () => {
        const { el: estandar } = await montar(Boton, {}, { default: () => 'A' });
        const { el: fantasma } = await montar(Boton, { variante: 'fantasma' }, { default: () => 'B' });
        const { el: plano } = await montar(Boton, { relieve: false }, { default: () => 'C' });

        expect(estandar.querySelector('button')!.classList.contains('relieve')).toBe(true);
        expect(fantasma.querySelector('button')!.classList.contains('relieve')).toBe(false);
        expect(plano.querySelector('button')!.classList.contains('relieve')).toBe(false);
    });

    it('con href es un enlace con el mismo aspecto, sin type ni disabled', async () => {
        const { el } = await montar(Boton, { href: '/admin' }, { default: () => 'Volver' });
        const enlace = el.querySelector('a')!;

        expect(el.querySelector('button')).toBeNull();
        expect(enlace.getAttribute('href')).toBe('/admin');
        expect(enlace.classList.contains('relieve')).toBe(true);
        expect(enlace.hasAttribute('type')).toBe(false);
    });
});

describe('Boton en relieve', () => {
    it('conserva el texto accesible y las capas decorativas quedan ocultas', async () => {
        const { el } = await montar(Boton, { relieve: true, cargando: true }, { default: () => 'Llamar' });
        const boton = el.querySelector('button')!;

        expect(boton.disabled).toBe(true);
        expect(boton.getAttribute('aria-busy')).toBe('true');
        expect(boton.querySelectorAll(':scope > [aria-hidden="true"]')).toHaveLength(2);
        expect(boton.textContent?.trim()).toBe('Llamar');
    });
});

describe('EstadoVacio', () => {
    it('muestra la insignia decorativa, el texto y la acción', async () => {
        const { el } = await montar(EstadoVacio, { titulo: 'Sin turnos', icono: 'ticket' }, { default: () => 'Actualizar' });

        expect(el.querySelector('[aria-hidden="true"] svg')).not.toBeNull();
        expect(el.textContent).toContain('Sin turnos');
        expect(el.textContent).toContain('Actualizar');
    });
});

describe('PanelLlamado', () => {
    it('muestra turno y destino', async () => {
        const { el } = await montar(PanelLlamado, { codigo: 'C-024', destino: 'Caja 3' });

        expect(el.textContent).toContain('C-024');
        expect(el.textContent).toContain('Caja 3');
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

    it('muestra encabezado con acciones, columna de acciones por fila y pie', async () => {
        const { el } = await montar(
            Tabla,
            { columnas, filas: [{ id: 1, codigo: 'C-024', servicio: 'Lab' }], claveFila: 'id', descripcion: 'x', titulo: 'Atendidos hoy' },
            {
                acciones: () => 'Exportar',
                'fila-acciones': () => 'Ver',
                pie: () => '1 turno',
            },
        );

        expect(el.querySelector('header h2')?.textContent).toBe('Atendidos hoy');
        expect(el.querySelector('header')?.textContent).toContain('Exportar');
        expect(el.querySelectorAll('thead th')).toHaveLength(3);
        expect(el.querySelector('tbody tr td:last-child')?.textContent?.trim()).toBe('Ver');
        expect(el.querySelector('footer')?.textContent).toContain('1 turno');
    });

    it('mientras carga pinta filas fantasma y marca aria-busy', async () => {
        const { el } = await montar(Tabla, { columnas, filas: [], claveFila: 'id', descripcion: 'x', cargando: true, filasCarga: 3 });

        expect(el.querySelector('section')?.getAttribute('aria-busy')).toBe('true');
        expect(el.querySelectorAll('tbody tr')).toHaveLength(3);
        expect(el.textContent).not.toContain('No hay registros');
    });

    it('sin filas muestra el texto vacío en toda la fila', async () => {
        const { el } = await montar(Tabla, { columnas, filas: [], claveFila: 'id', descripcion: 'x', textoVacio: 'Sin turnos hoy.' });
        const celda = el.querySelector('tbody td')!;

        expect(celda.getAttribute('colspan')).toBe('2');
        expect(celda.textContent?.trim()).toBe('Sin turnos hoy.');
        expect(celda.querySelector('svg')).not.toBeNull();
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
