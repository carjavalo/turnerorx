<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const page = usePage();
</script>

<template>
    <Head title="Panel" />

    <header class="flex flex-col gap-1">
        <p class="text-sm font-semibold tracking-widest text-tenue uppercase">{{ page.props.sede.nombre }}</p>
        <h1 class="font-display text-4xl font-bold text-huv">Hola, {{ page.props.auth.usuario?.nombre_completo }}</h1>
    </header>

    <section class="flex max-w-2xl flex-col gap-2 rounded-2xl border border-dashed border-borde bg-white p-8">
        <h2 class="text-lg font-semibold">Todavía no hay datos que mostrar</h2>
        <p class="text-[15px] leading-relaxed text-tenue">
            Aquí aparecerán los turnos del día y el estado de las cajas cuando se configuren los servicios y las cajas de la sede.
            Cada sección nueva se agrega sola al menú.
        </p>
    </section>
</template>
