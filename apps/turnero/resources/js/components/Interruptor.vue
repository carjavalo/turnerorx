<script setup lang="ts">
import { useId } from 'vue';

// Interruptor sí/no (role="switch"). Toda la fila es clicable; el detalle explica qué cambia.
const props = withDefaults(defineProps<{ etiqueta: string; detalle?: string; deshabilitado?: boolean }>(), {
    detalle: undefined,
    deshabilitado: false,
});

const activo = defineModel<boolean>({ required: true });
const id = useId();
</script>

<template>
    <div class="flex items-start justify-between gap-4" :class="{ 'opacity-60': props.deshabilitado }">
        <label :for="id" class="flex cursor-pointer flex-col gap-0.5" :class="{ 'cursor-not-allowed': props.deshabilitado }">
            <span class="text-[15px] font-semibold">{{ props.etiqueta }}</span>
            <span v-if="props.detalle" :id="`${id}-detalle`" class="text-sm text-tenue">{{ props.detalle }}</span>
        </label>
        <button
            :id="id"
            type="button"
            role="switch"
            :aria-checked="activo"
            :aria-describedby="props.detalle ? `${id}-detalle` : undefined"
            :disabled="props.deshabilitado"
            class="pulsable relative mt-0.5 inline-flex h-7 w-12 shrink-0 items-center rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-huv/40 focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed"
            :class="activo ? 'bg-huv' : 'bg-[#cfd8e3]'"
            @click="activo = !activo"
        >
            <span class="size-5 rounded-full bg-white shadow transition-transform duration-200 ease-(--ease-salida)" :class="activo ? 'translate-x-6' : 'translate-x-1'"></span>
        </button>
    </div>
</template>
