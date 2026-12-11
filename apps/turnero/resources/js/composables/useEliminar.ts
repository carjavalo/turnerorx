import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useNotificaciones } from '@/composables/useNotificaciones';

/**
 * Confirmación y envío de una eliminación en las páginas de administración. Si una regla de
 * negocio lo impide (p. ej. "tiene subservicios"), el backend vuelve con ese error y aquí se
 * muestra como notificación.
 *
 *   const eliminacion = useEliminar('/admin/cajas');
 *   eliminacion.pedir(caja.id, `Caja ${caja.numero_caja}`)  // abre el modal
 *   eliminacion.confirmar()                                  // envía DELETE
 */
export function useEliminar(base: string) {
    const { error } = useNotificaciones();
    const objetivo = ref<{ id: number; nombre: string } | null>(null);
    const abierto = ref(false);
    const enviando = ref(false);

    function pedir(id: number, nombre: string): void {
        objetivo.value = { id, nombre };
        abierto.value = true;
    }

    function confirmar(): void {
        if (!objetivo.value) {
            return;
        }
        router.delete(`${base}/${objetivo.value.id}`, {
            preserveScroll: true,
            onStart: () => (enviando.value = true),
            onFinish: () => (enviando.value = false),
            onSuccess: () => (abierto.value = false),
            onError: (errores) => {
                abierto.value = false;
                error(Object.values(errores)[0] ?? 'No se pudo eliminar.');
            },
        });
    }

    return { objetivo, abierto, enviando, pedir, confirmar };
}

/**
 * Errores que no corresponden a un campo del formulario (reglas de negocio como
 * "Debe quedar al menos un administrador") se muestran como notificación.
 */
export function avisarErroresSueltos(errores: Record<string, string>, campos: string[]): void {
    const { error } = useNotificaciones();
    for (const [clave, mensaje] of Object.entries(errores)) {
        if (!campos.includes(clave)) {
            error(mensaje);
        }
    }
}
