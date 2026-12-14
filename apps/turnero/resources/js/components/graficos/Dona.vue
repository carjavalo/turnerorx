<script setup lang="ts">
import { computed, ref } from 'vue';
import { colorSerie, GRIS_OTROS, PALETA } from '@/components/graficos/paleta';

// Gráfico circular (dona) para la parte de un todo: turnos por servicio, por resultado.
// El total va en el centro y la leyenda escribe cifra y porcentaje de cada porción, así se
// lee sin pasar el puntero y no depende solo del color. Más de 6 porciones: el resto se
// suma en «Otros» (gris). Entre porciones queda un hueco de 2 px del color de la superficie.
const props = withDefaults(
    defineProps<{
        titulo: string;
        datos: { clave: string | number; etiqueta: string; valor: number }[];
        centro?: string;
        unidad?: string;
        vacio?: string;
    }>(),
    { centro: 'turnos', unidad: 'turnos', vacio: 'Sin turnos en este periodo' },
);

const porciones = computed(() => {
    const ordenadas = props.datos.filter((d) => d.valor > 0);
    if (ordenadas.length <= PALETA.length) {
        return ordenadas.map((d, i) => ({ ...d, color: colorSerie(i) }));
    }
    const visibles = [...ordenadas].sort((a, b) => b.valor - a.valor).slice(0, PALETA.length - 1);
    const resto = ordenadas.filter((d) => !visibles.includes(d)).reduce((t, d) => t + d.valor, 0);
    return [...visibles.map((d, i) => ({ ...d, color: colorSerie(i) })), { clave: '__otros', etiqueta: 'Otros', valor: resto, color: GRIS_OTROS }];
});
const total = computed(() => porciones.value.reduce((t, d) => t + d.valor, 0));
const porcentaje = (v: number) => (total.value === 0 ? 0 : Math.round((v / total.value) * 100));

// Círculo de radio 15.915 → circunferencia 100: cada porción es su porcentaje.
const R = 15.915;
const arcos = computed(() => {
    let inicio = 0;
    return porciones.value.map((p) => {
        const largo = (p.valor / Math.max(1, total.value)) * 100;
        const hueco = porciones.value.length > 1 ? 0.6 : 0;
        const arco = { ...p, dash: `${Math.max(0, largo - hueco)} ${100 - Math.max(0, largo - hueco)}`, offset: 25 - inicio };
        inicio += largo;
        return arco;
    });
});

const activa = ref<string | number | null>(null);
const enCentro = computed(() => porciones.value.find((p) => p.clave === activa.value) ?? null);
</script>

<template>
    <figure class="flex flex-col gap-4">
        <figcaption class="sr-only">{{ titulo }}</figcaption>
        <div v-if="total === 0" class="grid h-44 place-items-center rounded-xl bg-fondo text-[15px] text-tenue">{{ vacio }}</div>
        <div v-else class="flex flex-col items-center gap-5 sm:flex-row sm:items-center">
            <div class="relative size-44 shrink-0" aria-hidden="true">
                <svg viewBox="0 0 42 42" class="size-full -rotate-0">
                    <circle cx="21" cy="21" :r="R" fill="none" stroke="#edf0f4" stroke-width="6" />
                    <circle
                        v-for="a in arcos"
                        :key="a.clave"
                        class="porcion"
                        cx="21"
                        cy="21"
                        :r="R"
                        fill="none"
                        :stroke="a.color"
                        :stroke-width="activa === a.clave ? 7.5 : 6"
                        :stroke-dasharray="a.dash"
                        :stroke-dashoffset="a.offset"
                        :opacity="activa === null || activa === a.clave ? 1 : 0.35"
                        @mouseenter="activa = a.clave"
                        @mouseleave="activa = null"
                    />
                </svg>
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span class="font-display text-[28px] leading-none font-bold text-tinta tabular-nums">{{ enCentro ? enCentro.valor : total }}</span>
                    <span class="mt-1 max-w-24 truncate text-xs text-tenue">{{ enCentro ? `${porcentaje(enCentro.valor)}% · ${enCentro.etiqueta}` : centro }}</span>
                </div>
            </div>
            <ul class="flex w-full min-w-0 flex-col gap-1">
                <li
                    v-for="p in porciones"
                    :key="p.clave"
                    class="grid grid-cols-[auto_minmax(0,1fr)_auto_auto] items-center gap-x-3 rounded-lg px-2 py-1.5 text-[15px] transition-colors duration-150"
                    :class="{ 'bg-fondo': activa === p.clave }"
                    @mouseenter="activa = p.clave"
                    @mouseleave="activa = null"
                >
                    <span class="size-3 rounded-[4px]" :style="{ background: p.color }" aria-hidden="true"></span>
                    <span class="truncate" :title="p.etiqueta">{{ p.etiqueta }}</span>
                    <strong class="tabular-nums">{{ p.valor }}</strong>
                    <span class="w-11 text-right text-sm text-tenue tabular-nums">{{ porcentaje(p.valor) }}%</span>
                </li>
            </ul>
        </div>
        <table class="sr-only">
            <caption>{{ titulo }}</caption>
            <tbody>
                <tr v-for="p in porciones" :key="p.clave">
                    <th scope="row">{{ p.etiqueta }}</th>
                    <td>{{ p.valor }} {{ unidad }} ({{ porcentaje(p.valor) }}%)</td>
                </tr>
            </tbody>
        </table>
    </figure>
</template>

<style scoped>
.porcion {
    transition:
        stroke-width 160ms var(--ease-salida),
        opacity 160ms var(--ease-salida);
}
@media (prefers-reduced-motion: reduce) {
    .porcion {
        transition: none;
    }
}
</style>
