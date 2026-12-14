<script setup lang="ts">
import { computed, ref } from 'vue';
import CampoTexto from '@/components/CampoTexto.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import { duracion, duracionEnPalabras, hora } from '@/lib/tiempo';
import type { CorreoAtendido } from '@/types/reportes';

// Correo por correo del canal no presencial, para verlo rápido: qué correo, quién lo atendió,
// cuándo llegó a la bandeja, cuándo quedó atendido, cuánto duró la atención y el tiempo total
// desde la llegada (debajo, cuánto de eso esperó en la bandeja antes de que alguien lo tomara).
const props = defineProps<{ correos: CorreoAtendido[]; total: number }>();

// Siempre con el día: el reporte puede abarcar varias semanas.
function fecha(iso: string | null): string {
    return iso ? `${new Date(iso).toLocaleDateString('es-CO', { day: 'numeric', month: 'short' })} · ${hora(iso)}` : '—';
}

const buscar = ref('');
const visibles = computed(() => {
    const q = buscar.value.trim().toLocaleLowerCase('es');
    return q === '' ? props.correos : props.correos.filter((c) => `${c.asunto} ${c.remitente} ${c.asesor}`.toLocaleLowerCase('es').includes(q));
});
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <p class="text-sm text-tenue">
                {{ total > correos.length ? `Los ${correos.length} más recientes de ${total} correos. El Excel trae todos.` : `${total} correo${total === 1 ? '' : 's'}, el más reciente primero.` }}
            </p>
            <CampoTexto v-if="correos.length > 5" v-model="buscar" etiqueta="Buscar correo, remitente o asesor" class="w-full sm:w-80" autocomplete="off" />
        </div>

        <EstadoVacio v-if="visibles.length === 0" compacto icono="reloj" titulo="Sin correos" :detalle="buscar ? 'Ningún correo coincide con la búsqueda.' : 'Nadie atendió correos en este periodo.'" />
        <div v-else class="-mx-2 max-h-[32rem] overflow-auto rounded-xl">
            <table class="w-full min-w-[760px] text-left text-[15px]">
                <thead class="sticky top-0 z-10 bg-fondo text-[13px] tracking-wide text-tenue uppercase">
                    <tr>
                        <th class="px-3 py-2.5 font-semibold">Correo</th>
                        <th class="px-3 py-2.5 font-semibold">Atendió</th>
                        <th class="px-3 py-2.5 font-semibold whitespace-nowrap">Recibido</th>
                        <th class="px-3 py-2.5 font-semibold whitespace-nowrap">Atendido</th>
                        <th class="px-3 py-2.5 text-right font-semibold whitespace-nowrap">Atención</th>
                        <th class="px-3 py-2.5 text-right font-semibold whitespace-nowrap">Tiempo total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#edf0f4]">
                    <tr v-for="(c, i) in visibles" :key="i" class="align-top">
                        <td class="max-w-[22rem] px-3 py-2.5">
                            <span class="line-clamp-1 font-semibold" :title="c.asunto">{{ c.asunto || 'Sin asunto' }}</span>
                            <span class="line-clamp-1 text-sm text-tenue" :title="c.remitente">{{ c.remitente }}</span>
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">{{ c.asesor }}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap tabular-nums">{{ fecha(c.recibido) }}</td>
                        <td class="px-3 py-2.5 whitespace-nowrap tabular-nums">{{ fecha(c.atendido) }}</td>
                        <td class="px-3 py-2.5 text-right tabular-nums">{{ duracion(c.atencion) }}</td>
                        <td class="px-3 py-2.5 text-right">
                            <span class="block font-semibold text-huv tabular-nums">{{ duracion(c.resolucion) }}</span>
                            <span v-if="c.espera !== null" class="block text-[13px] whitespace-nowrap text-tenue">esperó {{ duracionEnPalabras(c.espera) }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
