<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import AsesorLayout from '@/layouts/AsesorLayout.vue';

defineOptions({ layout: AsesorLayout });

const page = usePage();
</script>

<template>
    <Head title="Estación" />

    <section class="mx-auto flex w-full max-w-2xl flex-col items-start gap-3 rounded-2xl border border-dashed border-borde bg-white p-8">
        <h1 class="font-display text-3xl font-bold text-huv">Bienvenido, {{ page.props.auth.usuario?.nombre_completo }}</h1>
        <p class="text-[15px] leading-relaxed text-tenue">
            Para atender, primero se elige la caja. Esa selección y la estación con la cola en vivo se habilitan cuando el administrador configure las cajas de la sede.
        </p>
    </section>
</template>
