<script setup lang="ts">
import { useId } from 'vue';

// Casilla de verificación grande (toda la fila es clicable). `parcial` la muestra a medias
// (p. ej. un servicio con solo algunos subservicios elegidos).
const props = withDefaults(defineProps<{ etiqueta: string; detalle?: string; parcial?: boolean }>(), { detalle: undefined, parcial: false });

const marcada = defineModel<boolean>({ required: true });
const id = useId();
</script>

<template>
    <label :for="id" class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-fondo">
        <input
            :id="id"
            v-model="marcada"
            type="checkbox"
            :indeterminate="props.parcial && !marcada"
            class="size-5 shrink-0 cursor-pointer rounded accent-huv"
        />
        <span class="flex flex-1 flex-wrap items-baseline gap-x-2">
            <span class="text-[15px] font-medium">{{ props.etiqueta }}</span>
            <span v-if="props.detalle" class="text-sm text-tenue">{{ props.detalle }}</span>
        </span>
        <slot />
    </label>
</template>
