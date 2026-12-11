<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import Aviso from '@/components/Aviso.vue';
import Icono from '@/components/Icono.vue';
import Notificaciones from '@/components/Notificaciones.vue';

// Layout del asesor: barra superior compacta para dejar la pantalla al turno y la cola (DESIGN.md §7).
const page = usePage();
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Saltar al contenido</a>

        <header class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 bg-huv px-5 py-3 text-white sm:px-7">
            <div class="flex items-center gap-3">
                <span class="font-display text-xl font-bold">TURNERORX</span>
                <span class="rounded-full bg-white/15 px-2.5 py-1 text-[13px] font-semibold uppercase">{{ page.props.sede.codigo }}</span>
            </div>

            <nav v-if="page.props.navegacion.length > 1" aria-label="Asesor" class="flex flex-wrap gap-1">
                <Link
                    v-for="item in page.props.navegacion"
                    :key="item.url"
                    :href="item.url"
                    :aria-current="item.activo ? 'page' : undefined"
                    class="pulsable flex min-h-10 items-center gap-2 rounded-lg px-3 text-sm font-medium"
                    :class="item.activo ? 'bg-white text-huv' : 'text-white/90 hover:bg-white/10'"
                >
                    <Icono :nombre="item.icono" :tamano="18" />
                    {{ item.titulo }}
                </Link>
            </nav>

            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm">
                <span>{{ page.props.auth.usuario?.nombre_completo }}</span>
                <Link href="/logout" method="post" as="button" class="pulsable flex min-h-10 items-center gap-2 font-semibold underline-offset-4 hover:underline">
                    <Icono nombre="salir" :tamano="18" />
                    Salir
                </Link>
            </div>
        </header>

        <main id="contenido" class="flex flex-1 flex-col gap-6 p-5 sm:p-7">
            <Aviso v-if="page.props.aviso">{{ page.props.aviso }}</Aviso>
            <slot />
        </main>

        <Notificaciones />
    </div>
</template>
