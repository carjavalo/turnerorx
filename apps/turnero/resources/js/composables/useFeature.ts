import { usePage } from '@inertiajs/vue3';
import { computed, type ComputedRef } from 'vue';
import type { Feature } from '@/types/inertia';

/**
 * ¿Está activa esta capacidad en la sede? (F3-02). Solo decide qué mostrar:
 * el backend vuelve a comprobarla con el middleware `feature:` en cada ruta.
 *
 *   const transferir = useFeature('transfer');
 *   <button v-if="transferir">Transferir</button>
 */
export function useFeature(feature: Feature): ComputedRef<boolean> {
    const page = usePage();

    return computed(() => page.props.features[feature] === true);
}
