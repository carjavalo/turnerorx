<script setup lang="ts" generic="T extends Record<string, unknown>">
import EstadoVacio from '@/components/EstadoVacio.vue';
import type { NombreIcono } from '@/components/Icono.vue';

// Tabla base: marco con encabezado (título + cuadro de acciones), cuerpo y pie opcional.
// - Encabezados accesibles (caption, scope) y scroll horizontal en pantallas angostas.
// - `cargando` pinta filas fantasma para que la tabla no salte al llegar los datos.
// - Sin filas muestra EstadoVacio (o el slot `vacio`).
// - Slots: `acciones` (arriba a la derecha), `celda-<clave>`, `fila-acciones` (última
//   columna por fila), `vacio` y `pie` (totales, paginación, nota).
export interface Columna {
    clave: string;
    titulo: string;
    alinear?: 'izquierda' | 'derecha' | 'centro';
    ancho?: string;
}

withDefaults(
    defineProps<{
        columnas: Columna[];
        filas: T[];
        claveFila: Extract<keyof T, string>;
        descripcion: string;
        titulo?: string;
        detalle?: string;
        textoVacio?: string;
        detalleVacio?: string;
        iconoVacio?: NombreIcono;
        cargando?: boolean;
        filasCarga?: number;
        marco?: boolean;
    }>(),
    { titulo: undefined, detalle: undefined, textoVacio: undefined, detalleVacio: undefined, iconoVacio: undefined, cargando: false, filasCarga: 4, marco: true },
);

const alineacion = { izquierda: 'text-left', derecha: 'text-right', centro: 'text-center' } as const;
</script>

<template>
    <section
        class="flex min-w-0 flex-col"
        :class="marco ? 'overflow-hidden rounded-2xl border border-borde bg-white' : ''"
        :aria-busy="cargando || undefined"
    >
        <header v-if="titulo || $slots.acciones" class="flex flex-wrap items-center justify-between gap-3 px-6 pt-5 pb-4" :class="{ 'px-0': !marco }">
            <div class="flex min-w-0 flex-col gap-0.5">
                <h2 v-if="titulo" class="text-lg font-semibold">{{ titulo }}</h2>
                <p v-if="detalle" class="text-sm text-tenue">{{ detalle }}</p>
            </div>
            <div v-if="$slots.acciones" class="flex flex-wrap items-center gap-2">
                <slot name="acciones" />
            </div>
        </header>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-[15px] tabular-nums">
                <caption class="sr-only">{{ descripcion }}</caption>
                <thead>
                    <tr class="bg-fondo/70 text-xs tracking-wider text-tenue uppercase">
                        <th
                            v-for="c in columnas"
                            :key="c.clave"
                            scope="col"
                            class="px-4 py-2.5 font-semibold first:pl-6 last:pr-6"
                            :class="alineacion[c.alinear ?? 'izquierda']"
                            :style="c.ancho ? { width: c.ancho } : undefined"
                        >
                            {{ c.titulo }}
                        </th>
                        <th v-if="$slots['fila-acciones']" scope="col" class="px-4 py-2.5 pr-6 text-right font-semibold"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>

                <tbody v-if="cargando">
                    <tr v-for="n in filasCarga" :key="n" class="border-t border-[#e6ebf1]">
                        <td v-for="c in columnas" :key="c.clave" class="px-4 py-3.5 first:pl-6 last:pr-6">
                            <span class="block h-3.5 animate-pulse rounded bg-[#e6ebf1]" :style="{ width: `${45 + ((n * 17 + c.clave.length * 11) % 45)}%` }"></span>
                        </td>
                        <td v-if="$slots['fila-acciones']" class="px-4 pr-6"></td>
                    </tr>
                </tbody>

                <tbody v-else>
                    <tr v-for="fila in filas" :key="String(fila[claveFila])" class="fila animate-entra border-t border-[#e6ebf1]">
                        <td v-for="c in columnas" :key="c.clave" class="px-4 py-3 first:pl-6 last:pr-6" :class="alineacion[c.alinear ?? 'izquierda']">
                            <slot :name="`celda-${c.clave}`" :fila="fila" :valor="fila[c.clave]">{{ fila[c.clave] }}</slot>
                        </td>
                        <td v-if="$slots['fila-acciones']" class="px-4 py-2 pr-6 text-right whitespace-nowrap">
                            <slot name="fila-acciones" :fila="fila" />
                        </td>
                    </tr>
                    <tr v-if="filas.length === 0">
                        <td :colspan="columnas.length + ($slots['fila-acciones'] ? 1 : 0)" class="border-t border-[#e6ebf1]">
                            <slot name="vacio">
                                <EstadoVacio :titulo="textoVacio ?? 'No hay registros.'" :detalle="detalleVacio" :icono="iconoVacio" compacto />
                            </slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <footer v-if="$slots.pie" class="flex flex-wrap items-center justify-between gap-3 border-t border-[#e6ebf1] px-6 py-3.5 text-sm text-tenue" :class="{ 'px-0': !marco }">
            <slot name="pie" />
        </footer>
    </section>
</template>

<style scoped>
/* Hover de fila solo con puntero fino (DESIGN.md §5): en táctil se quedaría pegado. */
@media (hover: hover) and (pointer: fine) {
    .fila {
        transition: background-color 150ms var(--ease-salida);
    }
    .fila:hover {
        background-color: color-mix(in oklab, var(--color-fondo) 80%, transparent);
    }
}
</style>
