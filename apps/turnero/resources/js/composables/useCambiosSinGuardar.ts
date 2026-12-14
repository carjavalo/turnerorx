import { router } from '@inertiajs/vue3';
import type { Ref } from 'vue';
import { onUnmounted, ref } from 'vue';

/**
 * Cambios sin guardar en una pantalla de edición que no es un modal (DESIGN.md §9).
 *
 * Mientras `sucio` sea verdadero, cualquier navegación GET de Inertia (menú, enlaces) se
 * detiene y `preguntando` se enciende para que la pantalla muestre `ConfirmarSalida`.
 * Los envíos del propio formulario (POST/PUT/DELETE) no se detienen. Recargar o cerrar la
 * pestaña lo avisa el navegador con su propio diálogo.
 */
export function useCambiosSinGuardar(sucio: Ref<boolean>) {
    const preguntando = ref(false);
    let destino: string | null = null;
    let permitido = false;

    const quitar = router.on('before', (evento) => {
        const visita = evento.detail.visit;
        if (permitido || !sucio.value || visita.method !== 'get') {
            return;
        }
        destino = visita.url.toString();
        preguntando.value = true;
        evento.preventDefault();
    });

    function alSalir(evento: BeforeUnloadEvent): void {
        if (sucio.value) {
            evento.preventDefault();
        }
    }
    window.addEventListener('beforeunload', alSalir);

    onUnmounted(() => {
        quitar();
        window.removeEventListener('beforeunload', alSalir);
    });

    /** Sale sin guardar hacia donde iba. */
    function descartar(): void {
        preguntando.value = false;
        if (destino) {
            permitido = true;
            router.visit(destino, { onFinish: () => (permitido = false) });
        }
    }

    function seguir(): void {
        preguntando.value = false;
        destino = null;
    }

    return { preguntando, descartar, seguir };
}
