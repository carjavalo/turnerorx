<script setup lang="ts" generic="T extends Record<string, unknown>">
// Tabla de datos con encabezados accesibles, scroll horizontal en pantallas angostas y
// estado vacío. Cada celda se puede personalizar con el slot `celda-<clave>`.
export interface Columna {
    clave: string;
    titulo: string;
    alinear?: 'izquierda' | 'derecha' | 'centro';
}

defineProps<{
    columnas: Columna[];
    filas: T[];
    claveFila: Extract<keyof T, string>;
    descripcion: string;
    textoVacio?: string;
}>();

const alineacion = { izquierda: 'text-left', derecha: 'text-right', centro: 'text-center' } as const;
</script>

<template>
    <div class="overflow-x-auto">
        <table class="w-full border-collapse text-[15px] tabular-nums">
            <caption class="sr-only">{{ descripcion }}</caption>
            <thead>
                <tr class="text-[13px] text-tenue">
                    <th v-for="c in columnas" :key="c.clave" scope="col" class="px-3 py-2 font-semibold first:pl-0 last:pr-0" :class="alineacion[c.alinear ?? 'izquierda']">
                        {{ c.titulo }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="fila in filas" :key="String(fila[claveFila])" class="animate-entra border-t border-[#e6ebf1]">
                    <td v-for="c in columnas" :key="c.clave" class="px-3 py-2.5 first:pl-0 last:pr-0" :class="alineacion[c.alinear ?? 'izquierda']">
                        <slot :name="`celda-${c.clave}`" :fila="fila" :valor="fila[c.clave]">{{ fila[c.clave] }}</slot>
                    </td>
                </tr>
                <tr v-if="filas.length === 0">
                    <td :colspan="columnas.length" class="py-10 text-center text-sm text-tenue">
                        <slot name="vacio">{{ textoVacio ?? 'No hay registros.' }}</slot>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
