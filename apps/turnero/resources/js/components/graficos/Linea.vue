<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import { colorSerie } from '@/components/graficos/paleta';

// Línea en el tiempo (por hora, por día), con una o dos series en un solo eje.
// - Una serie: línea HUV con área suave debajo y el punto más alto marcado.
// - Dos o más: colores de la paleta categórica (validada) y leyenda arriba.
// Al pasar el puntero (o con las flechas, enfocada) una guía vertical muestra los valores de
// ese punto. Una tabla oculta da los datos a los lectores de pantalla.
const props = withDefaults(
    defineProps<{
        titulo: string;
        etiquetas: string[];
        series: { nombre: string; valores: number[] }[];
        // Texto largo de cada punto para el aviso ("lun 3 dic", "de 10:00 a 10:59").
        detalles?: string[];
        unidad?: string;
        alto?: number;
        cadaEtiqueta?: number;
        marcarMaximo?: boolean;
        vacio?: string;
    }>(),
    { detalles: undefined, unidad: 'turnos', alto: 200, cadaEtiqueta: 0, marcarMaximo: true, vacio: 'Sin turnos en este periodo' },
);

const idArea = useId();
const n = computed(() => props.etiquetas.length);
const maximoReal = computed(() => Math.max(0, ...props.series.flatMap((s) => s.valores)));
// Tope del eje redondeado hacia arriba a un número "limpio" para las guías.
const tope = computed(() => {
    const m = Math.max(1, maximoReal.value);
    const paso = 10 ** Math.floor(Math.log10(m));
    return Math.ceil(m / paso) * paso;
});
const guias = computed(() => [0.5, 1].map((f) => ({ f, valor: Math.round(tope.value * f) })));
const vacioTodo = computed(() => maximoReal.value === 0);
const salto = computed(() => props.cadaEtiqueta || Math.max(1, Math.ceil(n.value / 12)));
const unaSerie = computed(() => props.series.length === 1);

const x = (i: number) => (n.value <= 1 ? 50 : (i / (n.value - 1)) * 100);
const y = (v: number) => 100 - (v / tope.value) * 100;

function linea(valores: number[]): string {
    return valores.map((v, i) => `${i === 0 ? 'M' : 'L'}${x(i).toFixed(3)},${y(v).toFixed(3)}`).join(' ');
}
function area(valores: number[]): string {
    return `${linea(valores)} L${x(valores.length - 1)},100 L${x(0)},100 Z`;
}

const pico = computed(() => {
    const valores = props.series[0]?.valores ?? [];
    let i = 0;
    valores.forEach((v, j) => v > (valores[i] ?? 0) && (i = j));
    return { i, valor: valores[i] ?? 0 };
});

const activo = ref<number | null>(null);
function alMover(e: PointerEvent): void {
    const caja = (e.currentTarget as HTMLElement).getBoundingClientRect();
    const f = (e.clientX - caja.left) / caja.width;
    activo.value = Math.min(n.value - 1, Math.max(0, Math.round(f * (n.value - 1))));
}
function alTeclear(e: KeyboardEvent): void {
    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') {
        return;
    }
    e.preventDefault();
    const actual = activo.value ?? (e.key === 'ArrowRight' ? -1 : n.value);
    activo.value = Math.min(n.value - 1, Math.max(0, actual + (e.key === 'ArrowRight' ? 1 : -1)));
}
const ladoAviso = computed(() => (activo.value === null ? '' : x(activo.value) > 66 ? 'derecha' : x(activo.value) < 34 ? 'izquierda' : 'centro'));
</script>

<template>
    <figure class="flex flex-col gap-3">
        <figcaption class="sr-only">{{ titulo }}</figcaption>
        <ul v-if="!unaSerie" class="flex flex-wrap gap-x-5 gap-y-1 text-sm" aria-hidden="true">
            <li v-for="(s, k) in series" :key="s.nombre" class="flex items-center gap-2">
                <span class="h-0.5 w-4 rounded-full" :style="{ background: colorSerie(k) }"></span>{{ s.nombre }}
            </li>
        </ul>

        <div v-if="vacioTodo" class="grid place-items-center rounded-xl bg-fondo text-[15px] text-tenue" :style="{ height: `${alto}px` }">{{ vacio }}</div>
        <div v-else class="flex gap-2" aria-hidden="true">
            <!-- Eje Y: solo dos guías, recesivas -->
            <div class="relative w-8 shrink-0 text-right text-xs text-tenue tabular-nums" :style="{ height: `${alto}px` }">
                <span v-for="g in guias" :key="g.f" class="absolute right-0 -translate-y-1/2" :style="{ top: `${(1 - g.f) * 100}%` }">{{ g.valor }}</span>
                <span class="absolute right-0 bottom-0 translate-y-1/2">0</span>
            </div>
            <div class="flex min-w-0 flex-1 flex-col">
                <div
                    class="relative cursor-crosshair touch-none rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-huv/40"
                    :style="{ height: `${alto}px` }"
                    tabindex="0"
                    @pointermove="alMover"
                    @pointerdown="alMover"
                    @pointerleave="activo = null"
                    @keydown="alTeclear"
                    @blur="activo = null"
                >
                    <svg class="absolute inset-0 size-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none">
                        <defs>
                            <linearGradient :id="idArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="var(--color-huv)" stop-opacity="0.22" />
                                <stop offset="100%" stop-color="var(--color-huv)" stop-opacity="0" />
                            </linearGradient>
                        </defs>
                        <line v-for="g in guias" :key="g.f" x1="0" x2="100" :y1="(1 - g.f) * 100" :y2="(1 - g.f) * 100" stroke="#e6ebf1" stroke-dasharray="3 3" vector-effect="non-scaling-stroke" />
                        <line x1="0" x2="100" y1="100" y2="100" stroke="#c7d0db" vector-effect="non-scaling-stroke" />
                        <path v-if="unaSerie && series[0]" :d="area(series[0].valores)" :fill="`url(#${idArea})`" />
                        <path
                            v-for="(s, k) in series"
                            :key="s.nombre"
                            :d="linea(s.valores)"
                            fill="none"
                            :stroke="unaSerie ? 'var(--color-huv)' : colorSerie(k)"
                            stroke-width="2"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                            vector-effect="non-scaling-stroke"
                        />
                        <line v-if="activo !== null" :x1="x(activo)" :x2="x(activo)" y1="0" y2="100" stroke="#98a6b8" vector-effect="non-scaling-stroke" />
                    </svg>

                    <!-- Puntos en HTML para que no se deformen con el ancho -->
                    <span
                        v-if="unaSerie && marcarMaximo && activo === null && pico.valor > 0"
                        class="absolute flex -translate-x-1/2 -translate-y-full flex-col items-center pb-2"
                        :style="{ left: `${x(pico.i)}%`, top: `${y(pico.valor)}%` }"
                    >
                        <span class="rounded-md bg-huv px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-white tabular-nums">Pico · {{ pico.valor }}</span>
                    </span>
                    <span
                        v-if="unaSerie && marcarMaximo && activo === null && pico.valor > 0"
                        class="absolute size-2.5 -translate-1/2 rounded-full border-2 border-white bg-huv shadow"
                        :style="{ left: `${x(pico.i)}%`, top: `${y(pico.valor)}%` }"
                    ></span>
                    <template v-if="activo !== null">
                        <span
                            v-for="(s, k) in series"
                            :key="s.nombre"
                            class="absolute size-2.5 -translate-1/2 rounded-full border-2 border-white shadow"
                            :style="{ left: `${x(activo)}%`, top: `${y(s.valores[activo] ?? 0)}%`, background: unaSerie ? 'var(--color-huv)' : colorSerie(k) }"
                        ></span>
                        <div
                            class="aviso pointer-events-none absolute top-0 z-10 flex flex-col gap-0.5 rounded-lg bg-tinta px-3 py-2 text-sm whitespace-nowrap text-white shadow-lg"
                            :class="{ 'ml-3': ladoAviso === 'izquierda', '-ml-3 -translate-x-full': ladoAviso === 'derecha', '-translate-x-1/2 -translate-y-[calc(100%+8px)]': ladoAviso === 'centro' }"
                            :style="{ left: `${x(activo)}%` }"
                        >
                            <span class="text-xs text-white/70">{{ detalles?.[activo] ?? etiquetas[activo] }}</span>
                            <span v-for="(s, k) in series" :key="s.nombre" class="flex items-center gap-2">
                                <span v-if="!unaSerie" class="size-2 rounded-full" :style="{ background: colorSerie(k) }"></span>
                                <strong class="tabular-nums">{{ s.valores[activo] ?? 0 }}</strong>
                                <span class="text-white/80">{{ unaSerie ? unidad : s.nombre.toLowerCase() }}</span>
                            </span>
                        </div>
                    </template>
                </div>
                <div class="relative h-5 pt-1.5">
                    <span
                        v-for="(e, i) in etiquetas"
                        v-show="i % salto === 0"
                        :key="i"
                        class="absolute -translate-x-1/2 text-xs text-tenue tabular-nums"
                        :style="{ left: `${x(i)}%` }"
                    >{{ e }}</span
                    >
                </div>
            </div>
        </div>

        <table class="sr-only">
            <caption>{{ titulo }}</caption>
            <thead>
                <tr>
                    <th scope="col">Punto</th>
                    <th v-for="s in series" :key="s.nombre" scope="col">{{ s.nombre }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(e, i) in etiquetas" :key="i">
                    <th scope="row">{{ detalles?.[i] ?? e }}</th>
                    <td v-for="s in series" :key="s.nombre">{{ s.valores[i] ?? 0 }}</td>
                </tr>
            </tbody>
        </table>
    </figure>
</template>
