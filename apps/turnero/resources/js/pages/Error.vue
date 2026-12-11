<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Página de error (AppServiceProvider: Inertia::handleExceptionsUsing). Sin detalles técnicos.
const props = defineProps<{ estado: number }>();
const page = usePage();

const textos: Record<number, { titulo: string; detalle: string }> = {
    403: { titulo: 'No tiene permiso para ver esta página', detalle: 'Su usuario no tiene acceso a esta sección.' },
    404: { titulo: 'No encontramos esta página', detalle: 'Puede que la dirección esté mal escrita o que la página ya no exista.' },
    429: { titulo: 'Demasiadas solicitudes', detalle: 'Espere un momento antes de intentarlo de nuevo.' },
    500: { titulo: 'Algo salió mal', detalle: 'El error quedó registrado. Si se repite, avise a soporte.' },
    503: { titulo: 'Servicio no disponible', detalle: 'Intente de nuevo en un momento; si persiste, avise a soporte.' },
};

const texto = computed(() => textos[props.estado] ?? textos[500]!);
const destino = computed(() => (page.props.auth.usuario ? '/' : '/login'));
</script>

<template>
    <Head :title="texto.titulo" />

    <main class="grid min-h-screen place-items-center px-6">
        <div class="flex max-w-md animate-aparece flex-col items-center gap-4 text-center">
            <span class="font-display text-7xl font-bold text-huv tabular-nums">{{ estado }}</span>
            <h1 class="text-2xl font-semibold">{{ texto.titulo }}</h1>
            <p class="text-[15px] leading-relaxed text-tenue">{{ texto.detalle }}</p>
            <Link :href="destino" class="pulsable mt-2 inline-flex min-h-12 items-center rounded-[10px] bg-huv px-6 font-semibold text-white hover:bg-huv-oscuro">
                Volver al inicio
            </Link>
        </div>
    </main>
</template>
