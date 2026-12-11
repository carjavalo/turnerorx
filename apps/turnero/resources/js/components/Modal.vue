<script setup lang="ts">
import { nextTick, ref, useId, watch } from 'vue';
import Icono from '@/components/Icono.vue';

// Modal sobre <dialog> nativo: el navegador atrapa el foco, cierra con Esc y lo anuncia
// como diálogo. Entra con scale(0.96) → 1 en 220 ms y sale más rápido (DESIGN.md §5).
const abierto = defineModel<boolean>({ required: true });
// ancho: md (32rem) para confirmaciones, lg (42rem) para formularios de dos columnas.
withDefaults(defineProps<{ titulo: string; descripcion?: string; ancho?: 'md' | 'lg' }>(), { descripcion: undefined, ancho: 'md' });

const dialogo = ref<HTMLDialogElement | null>(null);
const saliendo = ref(false);
const idTitulo = useId();
const idDescripcion = useId();

watch(
    abierto,
    async (valor) => {
        await nextTick();
        const el = dialogo.value;
        if (!el) {
            return;
        }
        if (valor && !el.open) {
            saliendo.value = false;
            el.showModal();
        } else if (!valor && el.open) {
            saliendo.value = true;
            setTimeout(() => {
                el.close();
                saliendo.value = false;
            }, 140);
        }
    },
    { immediate: true },
);

function cerrar(): void {
    abierto.value = false;
}

// Clic en el fondo (fuera de la caja) cierra.
function alHacerClic(evento: MouseEvent): void {
    if (evento.target === dialogo.value) {
        cerrar();
    }
}
</script>

<template>
    <dialog
        ref="dialogo"
        :aria-labelledby="idTitulo"
        :aria-describedby="descripcion ? idDescripcion : undefined"
        :class="[{ 'modal-saliendo': saliendo }, ancho === 'lg' ? 'w-[min(94vw,42rem)]' : 'w-[min(92vw,32rem)]']"
        class="modal m-auto rounded-2xl bg-white p-0 text-tinta shadow-2xl backdrop:bg-tinta/45"
        @cancel.prevent="cerrar"
        @click="alHacerClic"
    >
        <div class="flex flex-col gap-5 p-7">
            <header class="flex items-start justify-between gap-4">
                <div class="flex flex-col gap-1">
                    <h2 :id="idTitulo" class="text-xl font-semibold">{{ titulo }}</h2>
                    <p v-if="descripcion" :id="idDescripcion" class="text-[15px] text-tenue">{{ descripcion }}</p>
                </div>
                <button type="button" class="pulsable -mt-1 -mr-2 flex size-11 items-center justify-center rounded-lg text-tenue hover:bg-fondo hover:text-tinta" aria-label="Cerrar" @click="cerrar">
                    <Icono nombre="cerrar" />
                </button>
            </header>
            <slot />
            <footer v-if="$slots.acciones" class="flex flex-wrap justify-end gap-3">
                <slot name="acciones" />
            </footer>
        </div>
    </dialog>
</template>

<style scoped>
.modal[open] {
    animation: modal-entra 220ms var(--ease-salida) both;
}
.modal[open]::backdrop {
    animation: fondo-entra 220ms var(--ease-salida) both;
}
.modal.modal-saliendo {
    animation: modal-sale 140ms var(--ease-salida) both;
}
.modal.modal-saliendo::backdrop {
    animation: fondo-sale 140ms var(--ease-salida) both;
}
@keyframes modal-entra {
    from {
        opacity: 0;
        transform: scale(0.96);
    }
}
@keyframes modal-sale {
    to {
        opacity: 0;
        transform: scale(0.97);
    }
}
@keyframes fondo-entra {
    from {
        opacity: 0;
    }
}
@keyframes fondo-sale {
    to {
        opacity: 0;
    }
}
</style>
