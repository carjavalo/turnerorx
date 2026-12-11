<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { onUnmounted, ref } from 'vue';
import Aviso from '@/components/Aviso.vue';
import Icono from '@/components/Icono.vue';
import Notificaciones from '@/components/Notificaciones.vue';

// Layout del administrador: menú lateral en escritorio, panel desplegable en celular.
const page = usePage();
const menuAbierto = ref(false);

const quitarEscucha = router.on('navigate', () => {
    menuAbierto.value = false;
});
onUnmounted(quitarEscucha);
</script>

<template>
    <div class="min-h-screen lg:grid lg:grid-cols-[248px_minmax(0,1fr)]">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Saltar al contenido</a>

        <header class="flex items-center justify-between gap-3 bg-huv px-5 py-3 text-white lg:hidden">
            <span class="font-display text-lg font-bold">TURNERORX</span>
            <button
                type="button"
                class="pulsable flex min-h-11 min-w-11 items-center justify-center rounded-lg hover:bg-white/10"
                :aria-expanded="menuAbierto"
                aria-controls="menu-admin"
                :aria-label="menuAbierto ? 'Cerrar menú' : 'Abrir menú'"
                @click="menuAbierto = !menuAbierto"
            >
                <Icono :nombre="menuAbierto ? 'cerrar' : 'menu'" :tamano="24" />
            </button>
        </header>

        <aside
            id="menu-admin"
            class="flex-col gap-6 bg-huv px-4 py-6 text-white lg:sticky lg:top-0 lg:flex lg:h-screen"
            :class="menuAbierto ? 'flex' : 'hidden'"
        >
            <div class="hidden flex-col gap-1 px-3 lg:flex">
                <span class="font-display text-xl font-bold">TURNERORX</span>
                <span class="text-sm text-white/80">{{ page.props.sede.nombre }}</span>
            </div>

            <nav aria-label="Administración" class="flex flex-col gap-1">
                <Link
                    v-for="item in page.props.navegacion"
                    :key="item.url"
                    :href="item.url"
                    :aria-current="item.activo ? 'page' : undefined"
                    class="pulsable flex min-h-11 items-center gap-3 rounded-lg px-3 font-medium transition-colors"
                    :class="item.activo ? 'bg-white text-huv' : 'text-white/90 hover:bg-white/10'"
                >
                    <Icono :nombre="item.icono" />
                    {{ item.titulo }}
                </Link>
            </nav>

            <div class="mt-auto flex flex-col gap-3 border-t border-white/15 px-3 pt-5">
                <div class="flex flex-col">
                    <span class="font-semibold">{{ page.props.auth.usuario?.nombre_completo }}</span>
                    <span class="text-sm text-white/75">Administrador</span>
                </div>
                <Link href="/logout" method="post" as="button" class="pulsable flex min-h-11 items-center gap-2 rounded-lg text-left font-medium text-white/90 hover:text-white">
                    <Icono nombre="salir" />
                    Cerrar sesión
                </Link>
            </div>
        </aside>

        <main id="contenido" class="flex min-w-0 flex-col gap-6 px-5 py-8 sm:px-10">
            <Aviso v-if="page.props.aviso">{{ page.props.aviso }}</Aviso>
            <slot />
        </main>

        <Notificaciones />
    </div>
</template>
