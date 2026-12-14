<script setup lang="ts">
// Superficie blanca, contorno por sombra (paneles del asesor y la administración).
defineProps<{ titulo?: string; detalle?: string }>();
</script>

<template>
    <section class="flex flex-col gap-4 superficie rounded-2xl p-6 sm:p-7">
        <header v-if="titulo || $slots.acciones" class="flex flex-wrap items-baseline justify-between gap-3">
            <div class="flex flex-col gap-0.5">
                <h2 v-if="titulo" class="text-[17px] font-semibold">{{ titulo }}</h2>
                <p v-if="detalle" class="text-sm text-tenue">{{ detalle }}</p>
            </div>
            <slot name="acciones" />
        </header>
        <slot />
    </section>
</template>
