<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import Aviso from '@/components/Aviso.vue';
import Icono from '@/components/Icono.vue';
import Notificaciones from '@/components/Notificaciones.vue';
import type { ItemMenu } from '@/types/inertia';

// Layout del administrador (DESIGN.md §8): menú lateral azul HUV.
// - Escritorio: amplio (272 px), con el nombre y una ayuda corta de cada sección, agrupadas.
//   Se pliega a un riel de iconos (80 px) que muestra el nombre al pasar el puntero; la
//   preferencia se recuerda en este equipo.
// - Celular: barra azul arriba y el menú entra como cajón desde la izquierda.
const page = usePage();
const cajonAbierto = ref(false);
const plegado = ref(false);
const CLAVE = 'turnero.menu.plegado';

onMounted(() => {
    plegado.value = localStorage.getItem(CLAVE) === '1';
});
watch(plegado, (v) => localStorage.setItem(CLAVE, v ? '1' : '0'));

const iniciales = computed(() =>
    (page.props.auth.usuario?.nombre_completo ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase())
        .join(''),
);

// Entradas seguidas del mismo grupo van bajo un mismo rótulo.
const grupos = computed(() => {
    const lista: { nombre: string; items: ItemMenu[] }[] = [];
    for (const item of page.props.navegacion) {
        const ultimo = lista.at(-1);
        if (ultimo && ultimo.nombre === item.grupo) {
            ultimo.items.push(item);
        } else {
            lista.push({ nombre: item.grupo, items: [item] });
        }
    }
    return lista;
});

const quitarEscucha = router.on('navigate', () => {
    cajonAbierto.value = false;
});
function alTeclear(e: KeyboardEvent): void {
    if (e.key === 'Escape' && cajonAbierto.value) {
        cajonAbierto.value = false;
    }
}
window.addEventListener('keydown', alTeclear);
onUnmounted(() => {
    quitarEscucha();
    window.removeEventListener('keydown', alTeclear);
});
</script>

<template>
    <div class="min-h-screen lg:flex">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Saltar al contenido</a>

        <!-- Barra superior (celular y tableta) -->
        <header class="menu-azul sticky top-0 z-30 flex items-center justify-between gap-3 px-4 py-2.5 text-white lg:hidden">
            <span class="flex items-center gap-2.5">
                <span aria-hidden="true" class="marca grid size-9 place-items-center rounded-[10px] font-display text-base font-bold">T</span>
                <span class="flex flex-col leading-tight">
                    <span class="font-display text-[17px] font-bold">TURNERO</span>
                    <span class="text-[12px] text-white/70">{{ page.props.sede.nombre }}</span>
                </span>
            </span>
            <button
                type="button"
                class="pulsable flex min-h-11 min-w-11 items-center justify-center rounded-lg text-white hover:bg-white/10"
                :aria-expanded="cajonAbierto"
                aria-controls="menu-admin"
                aria-label="Abrir menú"
                @click="cajonAbierto = true"
            >
                <Icono nombre="menu" :tamano="24" />
            </button>
        </header>

        <!-- Fondo del cajón en celular -->
        <div v-if="cajonAbierto" class="fondo-cajon fixed inset-0 z-40 bg-tinta/45 lg:hidden" aria-hidden="true" @click="cajonAbierto = false"></div>

        <aside
            id="menu-admin"
            class="menu-azul lateral fixed inset-y-0 left-0 z-50 flex w-[288px] flex-col text-white lg:sticky lg:top-0 lg:z-20 lg:h-screen lg:shrink-0 lg:translate-x-0"
            :class="[cajonAbierto ? 'translate-x-0' : '-translate-x-full', plegado ? 'lg:w-20' : 'lg:w-[272px]']"
        >
            <!-- Marca y botón para plegar -->
            <div class="flex items-center gap-3 px-4 pt-5 pb-4" :class="{ 'lg:flex-col lg:px-0': plegado }">
                <span aria-hidden="true" class="marca grid size-10 shrink-0 place-items-center rounded-xl font-display text-lg font-bold">T</span>
                <span class="flex min-w-0 flex-1 flex-col leading-tight" :class="{ 'lg:hidden': plegado }">
                    <span class="font-display text-lg font-bold">TURNERO</span>
                    <span class="truncate text-[13px] text-white/70">{{ page.props.sede.nombre }}</span>
                </span>
                <button
                    type="button"
                    class="pulsable hidden size-9 shrink-0 place-items-center rounded-lg text-white/75 hover:bg-white/10 hover:text-white lg:grid"
                    :aria-label="plegado ? 'Desplegar menú' : 'Plegar menú'"
                    :title="plegado ? 'Desplegar menú' : 'Plegar menú'"
                    :aria-expanded="!plegado"
                    aria-controls="menu-admin"
                    @click="plegado = !plegado"
                >
                    <Icono :nombre="plegado ? 'desplegar' : 'plegar'" :tamano="20" />
                </button>
                <button type="button" class="pulsable grid size-10 shrink-0 place-items-center rounded-lg text-white/80 hover:bg-white/10 lg:hidden" aria-label="Cerrar menú" @click="cajonAbierto = false">
                    <Icono nombre="cerrar" :tamano="22" />
                </button>
            </div>

            <nav aria-label="Administración" class="flex flex-1 flex-col gap-4 px-3 pb-4" :class="plegado ? 'overflow-y-auto lg:overflow-visible' : 'overflow-y-auto'">
                <div v-for="g in grupos" :key="g.nombre" class="flex flex-col gap-0.5">
                    <p class="px-3 pb-1 text-[11px] font-semibold tracking-[0.08em] text-white/55 uppercase" :class="{ 'lg:sr-only': plegado }">{{ g.nombre }}</p>
                    <span v-if="plegado" aria-hidden="true" class="mx-auto mb-1 hidden h-px w-8 bg-white/15 lg:block"></span>
                    <Link
                        v-for="item in g.items"
                        :key="item.url"
                        :href="item.url"
                        :aria-current="item.activo ? 'page' : undefined"
                        :aria-description="item.descripcion"
                        class="item pulsable group relative flex items-center gap-3 rounded-xl px-2.5 py-2 transition-colors duration-150"
                        :class="[item.activo ? 'activo bg-white text-huv' : 'text-white/85 hover:bg-white/10 hover:text-white', plegado ? 'lg:justify-center lg:px-0' : '']"
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-lg transition-colors duration-150"
                            :class="item.activo ? 'bg-huv-suave text-huv' : 'bg-white/10 text-white group-hover:bg-white/15'"
                        >
                            <Icono :nombre="item.icono" :tamano="19" />
                        </span>
                        <span class="flex min-w-0 flex-col leading-tight" :class="{ 'lg:hidden': plegado }">
                            <span class="truncate text-[15px] font-semibold">{{ item.titulo }}</span>
                            <span class="truncate text-[12.5px]" :class="item.activo ? 'text-huv/70' : 'text-white/60'">{{ item.descripcion }}</span>
                        </span>
                        <!-- Nombre al pasar el puntero, solo con el menú plegado -->
                        <span
                            v-if="plegado"
                            aria-hidden="true"
                            class="globo pointer-events-none absolute top-1/2 left-full z-50 ml-3 hidden flex-col rounded-lg bg-tinta px-3 py-2 text-left whitespace-nowrap text-white shadow-lg lg:flex"
                        >
                            <span class="text-sm font-semibold">{{ item.titulo }}</span>
                            <span class="text-[12px] text-white/70">{{ item.descripcion }}</span>
                        </span>
                    </Link>
                </div>
            </nav>

            <!-- Usuario -->
            <div class="border-t border-white/10 p-3">
                <div class="flex items-center gap-3 rounded-xl bg-white/10 px-3 py-2.5" :class="{ 'lg:flex-col lg:gap-2 lg:px-0': plegado }">
                    <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-full bg-white text-[13px] font-bold text-huv">{{ iniciales }}</span>
                    <span class="flex min-w-0 flex-1 flex-col leading-tight" :class="{ 'lg:hidden': plegado }">
                        <span class="truncate text-sm font-semibold">{{ page.props.auth.usuario?.nombre_completo }}</span>
                        <span class="text-[12.5px] text-white/65">Administrador</span>
                    </span>
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        class="pulsable grid size-9 shrink-0 place-items-center rounded-lg text-white/80 hover:bg-white/15 hover:text-white"
                        aria-label="Cerrar sesión"
                        title="Cerrar sesión"
                    >
                        <Icono nombre="salir" :tamano="18" />
                    </Link>
                </div>
            </div>
        </aside>

        <main id="contenido" class="mx-auto flex w-full max-w-[1400px] min-w-0 flex-1 flex-col gap-6 px-5 py-8 sm:px-10">
            <Aviso v-if="page.props.aviso">{{ page.props.aviso }}</Aviso>
            <slot />
        </main>

        <Notificaciones />
    </div>
</template>

<style scoped>
/* Azul HUV con un degradado leve y un brillo arriba: profundidad sin sumar colores. */
.menu-azul {
    background:
        radial-gradient(120% 60% at 0% 0%, rgb(255 255 255 / 0.1), transparent 60%),
        linear-gradient(180deg, var(--color-huv) 0%, var(--color-huv-oscuro) 100%);
}
.marca {
    background: #ffffff;
    color: var(--color-huv);
    box-shadow: 0 4px 12px -4px rgb(0 0 0 / 0.35);
}
/* Cajón en celular: transform. En escritorio el ancho cambia solo al plegar (poco frecuente). */
.lateral {
    transition:
        transform 280ms var(--ease-cajon),
        width 220ms var(--ease-salida);
}
.item.activo {
    box-shadow: 0 6px 16px -8px rgb(0 0 0 / 0.45);
}
.fondo-cajon {
    animation: aparece-fondo 200ms var(--ease-salida) both;
}
@keyframes aparece-fondo {
    from {
        opacity: 0;
    }
}
/* Globo con el nombre: entra tras una pausa corta para no parpadear al cruzar el menú. */
.globo {
    opacity: 0;
    transform: translate(-4px, -50%);
    transition:
        opacity 120ms var(--ease-salida),
        transform 120ms var(--ease-salida);
}
@media (hover: hover) and (pointer: fine) {
    .item:hover .globo {
        opacity: 1;
        transform: translate(0, -50%);
        transition-delay: 150ms;
    }
}
.item:focus-visible .globo {
    opacity: 1;
    transform: translate(0, -50%);
}
@media (prefers-reduced-motion: reduce) {
    .lateral,
    .globo {
        transition: none;
    }
}
</style>
