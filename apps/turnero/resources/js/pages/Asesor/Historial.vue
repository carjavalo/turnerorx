<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import AsesorLayout from '@/layouts/AsesorLayout.vue';
import type { FilaHistorial } from '@/types/estacion';

// Historial y cifras del asesor por día (F4-Q12).
defineOptions({ layout: AsesorLayout });

const props = defineProps<{
    dia: string;
    cifras: { atendidos: number; aplazados: number; transferidos: number; promedio_segundos: number | null; prioritarios: number };
    porServicio: { servicio: string; atendidos: number }[];
    turnos: FilaHistorial[];
    limites: { desde: string; hasta: string };
}>();

const dia = ref(props.dia);
function cambiarDia(): void {
    if (dia.value) {
        router.get('/asesor/historial', { dia: dia.value }, { preserveScroll: true, preserveState: true });
    }
}

const esHoy = computed(() => props.dia === props.limites.hasta);
const titulo = computed(() =>
    esHoy.value ? 'Hoy' : new Date(`${props.dia}T12:00:00`).toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long' }),
);
const maximo = computed(() => Math.max(1, ...props.porServicio.map((s) => s.atendidos)));

function duracion(segundos: number | null): string {
    if (segundos === null) {
        return '—';
    }
    return `${Math.floor(segundos / 60)}:${String(segundos % 60).padStart(2, '0')}`;
}
function hora(iso: string | null): string {
    return iso ? new Date(iso).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : '';
}

const etiquetas: Record<FilaHistorial['estado'], { texto: string; clase: string }> = {
    atendido: { texto: 'Atendido', clase: 'bg-exito-suave text-exito' },
    aplazado: { texto: 'Aplazado', clase: 'bg-pausa-suave text-pausa' },
    llamado: { texto: 'En atención', clase: 'bg-naranja-suave text-naranja-tinta' },
    transferido: { texto: 'Transferido', clase: 'bg-huv-suave text-huv' },
};
</script>

<template>
    <Head title="Historial" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="font-display text-4xl font-bold text-huv first-letter:uppercase">{{ titulo }}</h1>
                <p class="text-[15px] text-tenue">Los turnos que usted atendió. Puede revisar hasta 31 días atrás.</p>
            </div>
            <label class="flex flex-col gap-1.5 text-sm font-semibold">
                Día
                <input
                    v-model="dia"
                    type="date"
                    :min="limites.desde"
                    :max="limites.hasta"
                    class="min-h-12 rounded-xl border border-borde bg-white px-4 text-[17px] font-normal outline-none focus-visible:border-huv focus-visible:ring-4 focus-visible:ring-huv/15"
                    @change="cambiarDia"
                />
            </label>
        </header>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="flex flex-col gap-1 rounded-2xl bg-huv px-6 py-5 text-white">
                <dt class="text-sm font-semibold tracking-wide text-white/80 uppercase">Atendidos</dt>
                <dd class="font-display text-5xl font-bold tabular-nums">{{ cifras.atendidos }}</dd>
                <dd class="text-sm text-white/80">{{ cifras.prioritarios }} prioritario{{ cifras.prioritarios === 1 ? '' : 's' }}</dd>
            </div>
            <div class="flex flex-col gap-1 rounded-2xl border border-borde bg-white px-6 py-5">
                <dt class="text-sm font-semibold tracking-wide text-tenue uppercase">Tiempo promedio</dt>
                <dd class="font-display text-5xl font-bold text-huv tabular-nums">{{ duracion(cifras.promedio_segundos) }}</dd>
                <dd class="text-sm text-tenue">minutos por atención</dd>
            </div>
            <div class="flex flex-col gap-1 rounded-2xl border border-borde bg-white px-6 py-5">
                <dt class="text-sm font-semibold tracking-wide text-tenue uppercase">Aplazados</dt>
                <dd class="font-display text-5xl font-bold text-huv tabular-nums">{{ cifras.aplazados }}</dd>
                <dd class="text-sm text-tenue">siguen aplazados</dd>
            </div>
            <div class="flex flex-col gap-1 rounded-2xl border border-borde bg-white px-6 py-5">
                <dt class="text-sm font-semibold tracking-wide text-tenue uppercase">Transferidos</dt>
                <dd class="font-display text-5xl font-bold text-huv tabular-nums">{{ cifras.transferidos }}</dd>
                <dd class="text-sm text-tenue">a otro servicio</dd>
            </div>
        </dl>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)]">
            <Tarjeta titulo="Por servicio" detalle="Atendidos en el día">
                <EstadoVacio v-if="porServicio.length === 0" compacto icono="servicios" titulo="Sin atenciones" detalle="Aún no hay turnos atendidos este día." />
                <ul v-else class="flex flex-col gap-3">
                    <li v-for="s in porServicio" :key="s.servicio" class="flex flex-col gap-1.5">
                        <span class="flex justify-between gap-3 text-[15px]">
                            <span class="truncate">{{ s.servicio }}</span>
                            <strong class="tabular-nums">{{ s.atendidos }}</strong>
                        </span>
                        <span class="h-2 rounded-full bg-huv-suave">
                            <span class="block h-2 rounded-full bg-huv" :style="{ width: `${(s.atendidos / maximo) * 100}%` }"></span>
                        </span>
                    </li>
                </ul>
            </Tarjeta>

            <Tarjeta titulo="Turno por turno" :detalle="`${turnos.length} en el día`">
                <EstadoVacio v-if="turnos.length === 0" compacto icono="ticket" titulo="Sin turnos" detalle="No llamó turnos este día." />
                <ul v-else class="flex flex-col divide-y divide-[#e6ebf1]">
                    <li v-for="t in turnos" :key="t.clave" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                        <span class="w-14 text-sm text-tenue tabular-nums">{{ hora(t.hora) }}</span>
                        <span class="font-display text-2xl font-bold text-huv tabular-nums">{{ t.codigo }}</span>
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="truncate text-[15px]">{{ t.servicio }}</span>
                            <span v-if="t.detalle" class="truncate text-sm text-tenue">{{ t.detalle }}</span>
                        </span>
                        <span class="rounded-full px-3 py-1 text-sm font-semibold" :class="etiquetas[t.estado].clase">{{ etiquetas[t.estado].texto }}</span>
                        <span class="w-14 text-right text-[15px] tabular-nums">{{ duracion(t.duracion) }}</span>
                    </li>
                </ul>
            </Tarjeta>
        </div>
    </div>
</template>
