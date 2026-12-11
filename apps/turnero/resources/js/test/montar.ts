import { createApp, h, nextTick, type Component } from 'vue';

/**
 * Monta un componente en el DOM de happy-dom para probarlo sin dependencias extra.
 * Devuelve el contenedor y una función para desmontar.
 */
export async function montar(
    componente: Component,
    props: Record<string, unknown> = {},
    slots: Record<string, () => unknown> = {},
): Promise<{ el: HTMLElement; desmontar: () => void }> {
    const el = document.createElement('div');
    document.body.appendChild(el);

    const app = createApp({ render: () => h(componente, props, slots) });
    app.mount(el);
    await nextTick();

    return {
        el,
        desmontar: () => {
            app.unmount();
            el.remove();
        },
    };
}
