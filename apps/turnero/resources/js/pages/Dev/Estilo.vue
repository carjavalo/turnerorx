<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import CampoTexto from '@/components/CampoTexto.vue';

// Página de referencia del sistema visual (solo local y pruebas): comprueba que
// Inertia, Vue, Tailwind y las fuentes funcionan, y muestra los tokens aprobados.
const page = usePage();
const usuario = ref('');
const cedula = ref('1144 052 318');

const colores = [
    { nombre: 'Azul HUV', clase: 'bg-huv', uso: 'Marca y acciones' },
    { nombre: 'Azul noche', clase: 'bg-noche', uso: 'Fondo de la TV' },
    { nombre: 'Naranja HUV', clase: 'bg-naranja', uso: 'Llamado y prioridad' },
    { nombre: 'Naranja texto', clase: 'bg-naranja-texto', uso: 'Texto naranja sobre claro' },
    { nombre: 'Tinta', clase: 'bg-tinta', uso: 'Texto' },
    { nombre: 'Fondo', clase: 'bg-fondo border border-borde', uso: 'Superficies' },
];

const estados = [
    { texto: '● Llamado', clase: 'bg-naranja-suave text-naranja-tinta' },
    { texto: '◐ En atención', clase: 'bg-huv-suave text-huv' },
    { texto: '✓ Atendido', clase: 'bg-exito-suave text-exito' },
    { texto: '‖ Aplazado', clase: 'bg-pausa-suave text-pausa' },
    { texto: 'Prioritario', clase: 'bg-naranja font-bold text-[#1b0d02]' },
];
</script>

<template>
    <Head title="Sistema visual" />

    <main class="mx-auto flex max-w-6xl flex-col gap-10 px-6 py-12">
        <header class="flex flex-wrap items-end justify-between gap-6">
            <div class="flex flex-col gap-2">
                <p class="text-sm font-semibold tracking-widest text-tenue uppercase">{{ page.props.sede.nombre }} · Sistema visual</p>
                <h1 class="font-display text-5xl leading-tight font-bold text-huv">Claro desde lejos, rápido de cerca</h1>
            </div>
            <p class="max-w-sm text-[15px] leading-relaxed text-tenue">Referencia viva de documentation/DESIGN.md. Solo existe en local y en pruebas.</p>
        </header>

        <section aria-labelledby="t-colores" class="flex flex-col gap-4">
            <h2 id="t-colores" class="text-lg font-semibold">Colores</h2>
            <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                <li v-for="c in colores" :key="c.nombre" class="flex flex-col gap-2">
                    <span class="h-20 rounded-xl" :class="c.clase"></span>
                    <strong class="text-sm">{{ c.nombre }}</strong>
                    <span class="text-[13px] text-tenue">{{ c.uso }}</span>
                </li>
            </ul>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="flex flex-col gap-5 rounded-2xl border border-borde bg-white p-7">
                <h2 class="text-lg font-semibold">Componentes base</h2>
                <div class="flex flex-wrap gap-3">
                    <button type="button" class="pulsable min-h-12 rounded-[10px] bg-huv px-5 font-semibold text-white">Llamar siguiente</button>
                    <button type="button" class="pulsable min-h-12 rounded-[10px] border border-huv bg-white px-5 font-semibold text-huv">Rellamar</button>
                    <button type="button" class="pulsable min-h-12 rounded-[10px] px-5 font-medium underline">Aplazar</button>
                </div>
                <ul class="flex flex-wrap gap-2.5">
                    <li v-for="e in estados" :key="e.texto" class="rounded-full px-3 py-1.5 text-sm font-semibold" :class="e.clase">{{ e.texto }}</li>
                </ul>
                <div class="grid gap-4 sm:grid-cols-2">
                    <CampoTexto v-model="usuario" etiqueta="Usuario" autocompletar="username" />
                    <CampoTexto v-model="cedula" etiqueta="Cédula" />
                </div>
            </div>

            <div class="flex items-center justify-center rounded-2xl bg-noche p-8">
                <div class="w-full max-w-md rounded-[36px] bg-noche p-2.5 shadow-marco">
                    <div class="flex animate-aparece flex-col gap-1.5 rounded-[28px] bg-[#eef2f7] px-9 py-7 shadow-incrustado">
                        <span class="self-start rounded-full bg-naranja px-4 py-1.5 text-sm font-bold tracking-wider text-[#1b0d02] uppercase">Turno llamado</span>
                        <span class="font-display text-8xl leading-none font-bold text-huv tabular-nums">C-024</span>
                        <span class="font-display text-4xl font-bold">Caja 3</span>
                    </div>
                </div>
            </div>
        </section>
    </main>
</template>
