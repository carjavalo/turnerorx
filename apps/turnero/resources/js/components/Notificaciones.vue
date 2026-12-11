<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onUnmounted } from 'vue';
import Icono from '@/components/Icono.vue';
import { useNotificaciones } from '@/composables/useNotificaciones';

// Contenedor de notificaciones (va una vez en cada layout). aria-live las anuncia
// sin robar el foco; los errores usan role="alert". También muestra los avisos que el
// backend deja con Inertia::flash('exito' | 'error', ...) después de guardar.
const { notificaciones, quitar, exito, error } = useNotificaciones();

const quitarEscucha = router.on('flash', (evento) => {
    const { exito: textoExito, error: textoError } = evento.detail.flash;
    if (textoExito) {
        exito(textoExito);
    }
    if (textoError) {
        error(textoError);
    }
});

onUnmounted(quitarEscucha);

const tonos = {
    exito: 'bg-exito text-white',
    info: 'bg-tinta text-white',
    error: 'bg-naranja-texto text-white',
} as const;
</script>

<template>
    <div aria-live="polite" class="pointer-events-none fixed right-4 bottom-4 z-50 flex w-[min(92vw,24rem)] flex-col gap-2">
        <TransitionGroup name="notificacion">
            <div
                v-for="n in notificaciones"
                :key="n.id"
                :role="n.tono === 'error' ? 'alert' : 'status'"
                class="pointer-events-auto flex items-start gap-3 rounded-xl px-4 py-3 text-[15px] font-medium shadow-lg"
                :class="tonos[n.tono]"
            >
                <p class="m-0 flex-1">{{ n.texto }}</p>
                <button type="button" class="pulsable -my-1 -mr-2 flex size-8 items-center justify-center rounded-md hover:bg-white/15" aria-label="Cerrar aviso" @click="quitar(n.id)">
                    <Icono nombre="cerrar" :tamano="16" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.notificacion-enter-active {
    transition:
        opacity 220ms var(--ease-salida),
        transform 220ms var(--ease-salida);
}
.notificacion-leave-active {
    transition:
        opacity 150ms var(--ease-salida),
        transform 150ms var(--ease-salida);
}
.notificacion-enter-from {
    opacity: 0;
    transform: translateY(8px) scale(0.97);
}
.notificacion-leave-to {
    opacity: 0;
    transform: scale(0.97);
}
.notificacion-move {
    transition: transform 220ms var(--ease-salida);
}
</style>
