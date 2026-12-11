import { describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const pagina = reactive({ props: { features: { transfer: true, recall: false, general_queue: false, gmail_inbox: false } } });

vi.mock('@inertiajs/vue3', () => ({ usePage: () => pagina }));

const { useFeature } = await import('@/composables/useFeature');

describe('useFeature', () => {
    it('refleja la bandera compartida por el servidor y reacciona a cambios', () => {
        const transferir = useFeature('transfer');
        const cola = useFeature('general_queue');

        expect(transferir.value).toBe(true);
        expect(cola.value).toBe(false);

        pagina.props.features.general_queue = true;
        expect(cola.value).toBe(true);
    });
});
