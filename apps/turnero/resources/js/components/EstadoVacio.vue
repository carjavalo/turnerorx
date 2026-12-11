<script setup lang="ts">
// Qué mostrar cuando una lista no tiene datos: qué pasa y, si aplica, qué hacer.
defineProps<{ titulo: string; detalle?: string }>();
</script>

<template>
    <div class="flex flex-col items-center gap-2 px-6 py-10 text-center">
        <p class="text-base font-semibold">{{ titulo }}</p>
        <p v-if="detalle" class="max-w-sm text-sm leading-relaxed text-tenue">{{ detalle }}</p>
        <div v-if="$slots.default" class="mt-3"><slot /></div>
    </div>
</template>
