<script setup lang="ts">
// Relieve: From Uiverse.io by cssbuttons-io - https://uiverse.io/cssbuttons-io/evil-monkey-41
// MIT License, Copyright (c) cssbuttons-io (cssbuttons.io)
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

// Botón base (DESIGN.md §2, §4, §5). Mientras `cargando` queda deshabilitado y lo anuncia
// con aria-busy. Con `href` es un enlace de Inertia con el mismo aspecto; con `descarga`, un
// enlace normal que baja el archivo (Inertia no sirve para descargas).
//
// Estilo estándar: en relieve (botón 3D con canto y sombra que se levanta al pasar y se
// hunde al pulsar). `fantasma` es una acción de texto y siempre va plano; `:relieve="false"`
// deja plano cualquier otro.
const props = withDefaults(
    defineProps<{
        variante?: 'primario' | 'secundario' | 'exito' | 'suave' | 'fantasma' | 'peligro';
        tamano?: 'sm' | 'md' | 'lg' | 'xl' | 'kiosko';
        tipo?: 'button' | 'submit';
        href?: string;
        descarga?: boolean;
        cargando?: boolean;
        deshabilitado?: boolean;
        ancho?: boolean;
        relieve?: boolean;
    }>(),
    { variante: 'primario', tamano: 'md', tipo: 'button', href: undefined, descarga: false, cargando: false, deshabilitado: false, ancho: false, relieve: true },
);

const variantes = {
    primario: 'bg-huv text-white hover:bg-huv-oscuro',
    secundario: 'border border-huv bg-white text-huv hover:bg-huv-suave',
    exito: 'bg-exito text-white hover:brightness-110',
    suave: 'bg-pausa-suave text-pausa hover:brightness-95',
    fantasma: 'bg-transparent text-tinta underline-offset-4 hover:underline',
    peligro: 'border border-naranja-texto bg-white text-naranja-texto hover:bg-naranja-suave',
} as const;

// Color de la cara del botón en relieve; canto y sombra se derivan de él en el CSS.
// Peligro usa el naranja oscuro: el naranja vivo queda para "ahora" (llamado, prioridad).
const carasRelieve = {
    primario: { cara: 'var(--color-huv)', texto: '#ffffff' },
    secundario: { cara: 'var(--color-huv-suave)', texto: 'var(--color-huv)' },
    exito: { cara: 'var(--color-exito)', texto: '#ffffff' },
    suave: { cara: 'var(--color-pausa-suave)', texto: 'var(--color-pausa)' },
    fantasma: { cara: 'var(--color-fondo)', texto: 'var(--color-tinta)' },
    peligro: { cara: 'var(--color-naranja-texto)', texto: '#ffffff' },
} as const;

const tamanos = {
    // sm: acciones dentro de tablas (escritorio de administración); el resto, táctil.
    sm: 'min-h-9 rounded-lg px-2.5 text-sm',
    md: 'min-h-12 rounded-[10px] px-5 text-base',
    lg: 'min-h-14 rounded-xl px-6 text-lg',
    xl: 'min-h-[120px] rounded-3xl px-10 text-3xl',
    // Kiosko (DESIGN.md §4): 156 px de alto, a lo ancho, texto de 44 px.
    kiosko: 'min-h-[156px] rounded-[28px] px-10 text-[44px] leading-tight',
} as const;

const radios = { sm: '8px', md: '10px', lg: '12px', xl: '24px', kiosko: '28px' } as const;

const enRelieve = computed(() => props.relieve && props.variante !== 'fantasma');
const etiqueta = computed(() => (props.href ? (props.descarga ? 'a' : Link) : 'button'));
const inactivo = computed(() => props.deshabilitado || props.cargando);

// Atributos que solo aplican a <button> (un enlace no tiene type ni disabled).
const atributos = computed(() =>
    props.href
        ? { href: props.href, download: props.descarga || undefined, 'aria-disabled': inactivo.value || undefined }
        : { type: props.tipo, disabled: inactivo.value },
);

const clases = computed(() => [variantes[props.variante], tamanos[props.tamano], props.ancho ? 'w-full' : '']);

const estiloRelieve = computed(() => ({
    '--cara': carasRelieve[props.variante].cara,
    '--texto': carasRelieve[props.variante].texto,
    '--radio': radios[props.tamano],
}));
</script>

<template>
    <component
        :is="etiqueta"
        v-if="enRelieve"
        v-bind="atributos"
        :aria-busy="cargando || undefined"
        class="relieve relative inline-block cursor-pointer touch-manipulation border-0 bg-transparent p-0 align-middle font-semibold no-underline select-none focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-huv disabled:cursor-not-allowed disabled:opacity-60 aria-disabled:pointer-events-none aria-disabled:opacity-60"
        :class="{ 'w-full': ancho }"
        :style="estiloRelieve"
    >
        <span aria-hidden="true" class="relieve-sombra"></span>
        <span aria-hidden="true" class="relieve-canto"></span>
        <span class="relieve-cara flex items-center justify-center gap-2.5 whitespace-nowrap" :class="tamanos[tamano]">
            <span v-if="cargando" aria-hidden="true" class="size-5 animate-spin rounded-full border-2 border-current/30 border-t-current"></span>
            <slot />
        </span>
    </component>

    <component
        :is="etiqueta"
        v-else
        v-bind="atributos"
        :aria-busy="cargando || undefined"
        class="pulsable inline-flex items-center justify-center gap-2.5 font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-huv/40 focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 aria-disabled:pointer-events-none aria-disabled:opacity-60"
        :class="clases"
    >
        <span v-if="cargando" aria-hidden="true" class="size-5 animate-spin rounded-full border-2 border-current/30 border-t-current"></span>
        <slot />
    </component>
</template>

<style scoped>
/*
 * From Uiverse.io by cssbuttons-io - https://uiverse.io/cssbuttons-io/evil-monkey-41
 * MIT License, Copyright (c) cssbuttons-io (cssbuttons.io)
 *
 * Adaptado: clases con prefijo `relieve-`, colores HUV por variable (--cara), hover solo con
 * puntero fino y sin movimiento con prefers-reduced-motion. Tiempos y curvas, iguales. El
 * hover original aclaraba todo con brightness(110%); aquí la cara se oscurece levemente.
 */

.relieve-sombra,
.relieve-canto {
    position: absolute;
    inset: 0;
    border-radius: var(--radio);
}
.relieve-sombra {
    background: hsl(0deg 0% 0% / 0.25);
    transform: translateY(2px);
    transition: transform 600ms cubic-bezier(0.3, 0.7, 0.4, 1);
}
.relieve-canto {
    --canto: color-mix(in oklab, var(--cara) 62%, black);
    --canto-borde: color-mix(in oklab, var(--cara) 35%, black);
    background: linear-gradient(to left, var(--canto-borde) 0%, var(--canto) 8%, var(--canto) 92%, var(--canto-borde) 100%);
}
.relieve-cara {
    position: relative;
    border-radius: var(--radio);
    background: var(--cara);
    color: var(--texto);
    transform: translateY(-4px);
    transition:
        transform 600ms cubic-bezier(0.3, 0.7, 0.4, 1),
        background-color 200ms var(--ease-salida);
}

@media (hover: hover) and (pointer: fine) {
    /* Al pasar, la cara se oscurece un poco hacia el tono del canto (no se aclara a blanco). */
    .relieve:not(:disabled, [aria-disabled='true']):hover .relieve-cara {
        background: color-mix(in oklab, var(--cara) 90%, black);
    }
    .relieve:not(:disabled, [aria-disabled='true']):hover .relieve-cara {
        transform: translateY(-6px);
        transition:
            transform 250ms cubic-bezier(0.3, 0.7, 0.4, 1.5),
            background-color 200ms var(--ease-salida);
    }
    .relieve:not(:disabled, [aria-disabled='true']):hover .relieve-sombra {
        transform: translateY(4px);
        transition: transform 250ms cubic-bezier(0.3, 0.7, 0.4, 1.5);
    }
}
.relieve:not(:disabled, [aria-disabled='true']):active .relieve-cara {
    transform: translateY(-2px);
    transition: transform 34ms;
}
.relieve:not(:disabled, [aria-disabled='true']):active .relieve-sombra {
    transform: translateY(1px);
    transition: transform 34ms;
}

@media (prefers-reduced-motion: reduce) {
    .relieve,
    .relieve-cara,
    .relieve-sombra {
        transition: none !important;
    }
}
</style>
