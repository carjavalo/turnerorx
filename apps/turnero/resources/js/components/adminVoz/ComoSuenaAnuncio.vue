<script setup lang="ts">
// Explica cómo se arma un anuncio: cada pieza es un .mp3 de una carpeta. Con `faltantes`
// marca en naranja las piezas de la prueba que no tienen audio; con `sonando`, late suave.
const props = withDefaults(defineProps<{ codigo: string; numero: string; caja: string; faltantes?: string[]; sonando?: boolean }>(), {
    faltantes: () => [],
    sonando: false,
});

type Pieza = { texto: string; carpeta: 'frases' | 'letras' | 'numeros'; archivo: string };

function piezas(): Pieza[] {
    const lista: Pieza[] = [{ texto: 'Turno', carpeta: 'frases', archivo: 'frases/turno.mp3' }];
    for (const c of props.codigo.toUpperCase().split('')) {
        if (/[A-Z]/.test(c)) {
            lista.push({ texto: c, carpeta: 'letras', archivo: `letras/${c}.mp3` });
        }
    }
    lista.push({ texto: props.numero || '—', carpeta: 'numeros', archivo: `numeros/${props.numero}.mp3` });
    lista.push({ texto: 'diríjase a la caja número', carpeta: 'frases', archivo: 'frases/dirigirse-caja-numero.mp3' });
    lista.push({ texto: props.caja || '—', carpeta: 'numeros', archivo: `numeros/${props.caja}.mp3` });
    return lista;
}

const colores = { frases: 'bg-huv-suave text-huv', letras: 'bg-exito-suave text-exito', numeros: 'bg-pausa-suave text-pausa' } as const;
// Los números grandes se arman con varias piezas (137 = cien + treinta y siete): solo se
// marca la pieza exacta; la lista completa de lo que falta va en el aviso de la página.
const falta = (p: Pieza): boolean => props.faltantes.includes(p.archivo);
</script>

<template>
    <div class="flex flex-col gap-3">
        <ol class="flex flex-wrap items-center gap-1.5" :class="{ sonando }" aria-label="Piezas del anuncio, en orden">
            <li v-for="(p, i) in piezas()" :key="i" class="flex items-center gap-1.5">
                <span
                    class="pieza rounded-lg px-2.5 py-1 font-display text-[15px] font-semibold tabular-nums"
                    :class="falta(p) ? 'bg-naranja-suave text-naranja-texto ring-1 ring-naranja-texto/40' : colores[p.carpeta]"
                    :style="{ animationDelay: `${i * 120}ms` }"
                    :title="p.archivo"
                >
                    {{ p.texto }}
                </span>
                <span v-if="i < piezas().length - 1" aria-hidden="true" class="text-tenue/60">›</span>
            </li>
        </ol>
        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-tenue">
            <li class="flex items-center gap-1.5"><span aria-hidden="true" class="size-2.5 rounded-sm bg-huv"></span>frases/</li>
            <li class="flex items-center gap-1.5"><span aria-hidden="true" class="size-2.5 rounded-sm bg-exito"></span>letras/</li>
            <li class="flex items-center gap-1.5"><span aria-hidden="true" class="size-2.5 rounded-sm bg-pausa"></span>numeros/</li>
        </ul>
    </div>
</template>

<style scoped>
.sonando .pieza {
    animation: latido 1.2s var(--ease-salida) infinite;
}
@keyframes latido {
    50% {
        opacity: 0.55;
    }
}
@media (prefers-reduced-motion: reduce) {
    .sonando .pieza {
        animation: none;
    }
}
</style>
