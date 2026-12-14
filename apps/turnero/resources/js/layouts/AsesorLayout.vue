<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Aviso from '@/components/Aviso.vue';
import Icono from '@/components/Icono.vue';
import Notificaciones from '@/components/Notificaciones.vue';

// Layout del asesor: barra superior azul HUV y compacta, para dejar la pantalla al turno y
// la cola (DESIGN.md §7). La navegación es un control segmentado: la sección actual en blanco.
const page = usePage();

const iniciales = computed(() =>
    (page.props.auth.usuario?.nombre_completo ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase())
        .join(''),
);
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Saltar al contenido</a>

        <header
            class="barra-azul sticky top-0 z-30 flex flex-wrap items-center justify-between gap-x-6 gap-y-2 px-5 py-2.5 text-white shadow-[0_6px_16px_-10px_rgb(6_40_90/0.6)] sm:px-7"
        >
            <div class="flex items-center gap-2.5">
                <span aria-hidden="true" class="grid size-9 place-items-center rounded-[10px] bg-white font-display text-base font-bold text-huv shadow-[0_4px_12px_-4px_rgb(0_0_0/0.35)]">T</span>
                <span class="font-display text-lg font-bold">TURNERO</span>
                <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[12px] font-semibold tracking-wide text-white uppercase">{{ page.props.sede.codigo }}</span>
            </div>

            <nav v-if="page.props.navegacion.length > 1" aria-label="Asesor" class="flex flex-wrap gap-1 rounded-xl bg-white/10 p-1">
                <Link
                    v-for="item in page.props.navegacion"
                    :key="item.url"
                    :href="item.url"
                    :aria-current="item.activo ? 'page' : undefined"
                    class="pulsable flex min-h-10 items-center gap-2 rounded-lg px-3.5 text-sm transition-colors"
                    :class="item.activo ? 'bg-white font-semibold text-huv shadow-[0_4px_12px_-6px_rgb(0_0_0/0.4)]' : 'font-medium text-white/80 hover:bg-white/10 hover:text-white'"
                >
                    <Icono :nombre="item.icono" :tamano="18" />
                    {{ item.titulo }}
                </Link>
            </nav>

            <div class="flex items-center gap-3">
                <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full bg-white text-[12px] font-bold text-huv">{{ iniciales }}</span>
                <span class="hidden text-sm font-medium sm:inline">{{ page.props.auth.usuario?.nombre_completo }}</span>
                <Link href="/logout" method="post" as="button" class="pulsable flex min-h-10 items-center gap-2 rounded-lg px-2.5 text-sm font-semibold text-white/85 hover:bg-white/10 hover:text-white">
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

<style scoped>
.barra-azul {
    background:
        radial-gradient(80% 140% at 0% 0%, rgb(255 255 255 / 0.1), transparent 60%),
        linear-gradient(90deg, var(--color-huv) 0%, var(--color-huv-oscuro) 100%);
}
</style>
