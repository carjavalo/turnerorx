<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import { fechaCorta } from '@/lib/tiempo';
import type { CorreoDetalle } from '@/types/noPresencial';

// Un correo de la bandeja (F4-N03). El HTML se muestra en un iframe aislado (sandbox sin
// scripts ni acceso a la página), porque viene de fuera del hospital.
const props = defineProps<{ correo: CorreoDetalle; puedeAtender: boolean; enviando: boolean }>();
const emit = defineEmits<{ atender: [nota: string]; cerrar: [] }>();

const nota = ref('');
watch(
    () => props.correo.id,
    () => (nota.value = ''),
);

const documento = computed(() => {
    const seguro = '<meta http-equiv="Content-Security-Policy" content="script-src \'none\'; object-src \'none\'"><base target="_blank">';
    const estilo = '<style>body{font-family:system-ui,sans-serif;font-size:15px;line-height:1.5;color:#1d2939;margin:16px;word-wrap:break-word}img{max-width:100%;height:auto}</style>';

    return props.correo.html ? seguro + estilo + props.correo.html : null;
});

const estado = computed(() => {
    const c = props.correo;
    if (c.estado === 'atendido') {
        return `Ya fue atendido${c.asesor ? ` por ${c.mio ? 'usted' : c.asesor}` : ''}.`;
    }
    if (c.estado === 'en_atencion') {
        return c.mio ? 'Usted lo está atendiendo.' : `Lo está atendiendo ${c.asesor}.`;
    }

    return null;
});

function tamano(bytes: number): string {
    return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}
</script>

<template>
    <article class="flex flex-col gap-4">
        <header class="flex flex-col gap-1">
            <div class="flex items-start justify-between gap-3">
                <h3 class="text-xl font-semibold break-words">{{ correo.asunto }}</h3>
                <Boton variante="fantasma" tamano="sm" @click="emit('cerrar')">Cerrar</Boton>
            </div>
            <p class="text-[15px] break-words">{{ correo.remitente }}</p>
            <p class="text-sm text-tenue">{{ fechaCorta(correo.fecha) }}</p>
            <p v-if="estado" class="mt-1 rounded-xl bg-pausa-suave px-4 py-2 text-[15px] font-semibold text-pausa">{{ estado }}</p>
        </header>

        <iframe
            v-if="documento"
            :srcdoc="documento"
            sandbox="allow-popups allow-popups-to-escape-sandbox"
            referrerpolicy="no-referrer"
            title="Contenido del correo"
            class="h-[26rem] w-full rounded-xl border border-borde bg-white"
        ></iframe>
        <pre v-else class="max-h-[26rem] overflow-auto rounded-xl border border-borde bg-white p-4 font-sans text-[15px] whitespace-pre-wrap">{{ correo.texto || '(Sin contenido)' }}</pre>

        <ul v-if="correo.adjuntos.length" class="flex flex-wrap gap-2" aria-label="Adjuntos">
            <li v-for="a in correo.adjuntos" :key="a.parte">
                <Boton variante="suave" tamano="sm" :href="`/asesor/no-presencial/correos/${correo.id}/adjuntos/${a.parte}`" descarga>
                    {{ a.nombre }} · {{ tamano(a.tamano) }}
                </Boton>
            </li>
        </ul>

        <form v-if="correo.estado === 'disponible'" class="flex flex-col gap-3 border-t border-borde pt-4 sm:flex-row sm:items-end" @submit.prevent="emit('atender', nota)">
            <CampoTexto v-model="nota" etiqueta="Nota de gestión (opcional)" maxlength="250" class="flex-1" />
            <Boton tipo="submit" tamano="lg" :cargando="enviando" :deshabilitado="!puedeAtender">Atender este correo</Boton>
        </form>
    </article>
</template>
