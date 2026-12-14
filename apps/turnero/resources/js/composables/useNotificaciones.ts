import { readonly, ref } from 'vue';

/**
 * Notificaciones breves ("Turno transferido", "No se pudo llamar") que se muestran en la
 * esquina y se van solas. Estado global: cualquier pantalla las emite y el layout las pinta
 * con <Notificaciones />.
 */
export type TonoNotificacion = 'exito' | 'info' | 'error';

export interface Notificacion {
    id: number;
    texto: string;
    tono: TonoNotificacion;
}

/** Máximo visibles a la vez: las más viejas salen primero. */
const MAXIMO = 3;

const lista = ref<Notificacion[]>([]);
let siguienteId = 1;

function quitar(id: number): void {
    lista.value = lista.value.filter((n) => n.id !== id);
}

function notificar(texto: string, tono: TonoNotificacion = 'info', duracionMs = tono === 'error' ? 6000 : 4000): number {
    const id = siguienteId++;
    lista.value = [...lista.value, { id, texto, tono }].slice(-MAXIMO);
    setTimeout(() => quitar(id), duracionMs);

    return id;
}

export function useNotificaciones() {
    return {
        notificaciones: readonly(lista),
        notificar,
        exito: (texto: string) => notificar(texto, 'exito'),
        error: (texto: string) => notificar(texto, 'error'),
        quitar,
    };
}
