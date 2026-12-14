<script setup lang="ts">
import type { IconoMenu } from '@/types/inertia';

// Iconos de trazo (24×24, currentColor) para el menú y las acciones. Decorativos: el texto va al lado.
export type NombreIcono = IconoMenu | 'salir' | 'menu' | 'cerrar' | 'ojo' | 'ojo-tachado' | 'alerta' | 'reloj' | 'buscar' | 'ticket' | 'check' | 'mas' | 'plegar' | 'desplegar' | 'sube' | 'baja';
type Nombre = NombreIcono;

defineProps<{ nombre: Nombre; tamano?: number }>();

const trazos: Record<Nombre, string[]> = {
    panel: ['M4 4h7v7H4z', 'M13 4h7v4h-7z', 'M13 10h7v10h-7z', 'M4 13h7v7H4z'],
    servicios: ['M4 6h16', 'M4 12h16', 'M4 18h10'],
    cajas: ['M3 7h18v12H3z', 'M8 7V5h8v2', 'M3 12h18'],
    usuarios: ['M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M2 21v-1a6 6 0 0 1 12 0v1', 'M16 3.5a4 4 0 0 1 0 7', 'M18 14a6 6 0 0 1 4 6v1'],
    tv: ['M3 5h18v12H3z', 'M8 21h8', 'M12 17v4'],
    reportes: ['M4 20V10', 'M10 20V4', 'M16 20v-7', 'M22 20H2'],
    estacion: ['M4 5h16v10H4z', 'M2 19h20', 'M9 15v4', 'M15 15v4'],
    bandeja: ['M3 13l3-8h12l3 8', 'M3 13v6h18v-6', 'M3 13h5l1 3h6l1-3h5'],
    salir: ['M15 4h4v16h-4', 'M10 8l-4 4 4 4', 'M6 12h11'],
    menu: ['M4 7h16', 'M4 12h16', 'M4 17h16'],
    cerrar: ['M6 6l12 12', 'M18 6L6 18'],
    ojo: ['M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z'],
    'ojo-tachado': ['M3 3l18 18', 'M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.1', 'M6.6 6.6C3.8 8.4 2 12 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.4-1.6', 'M9.9 9.9a3 3 0 0 0 4.2 4.2'],
    alerta: ['M12 3l10 18H2z', 'M12 10v4', 'M12 17.5v.5'],
    reloj: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M12 7v5l3 2'],
    buscar: ['M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14z', 'M16 16l5 5'],
    ticket: ['M4 6h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4z', 'M10 6v12'],
    check: ['M5 12l5 5 9-10'],
    soporte: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6', 'M12 17.5v.5'],
    voz: ['M4 10v4h4l5 4V6l-5 4z', 'M16 9a4 4 0 0 1 0 6', 'M19 6.5a8 8 0 0 1 0 11'],
    papelera: ['M4 7h16', 'M9 7V4h6v3', 'M6 7l1 13h10l1-13', 'M10 11v6', 'M14 11v6'],
    llave: ['M8 15a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M11 11h10', 'M17 11v3', 'M21 11v4'],
    mas: ['M12 5v14', 'M5 12h14'],
    plegar: ['M3 4h18v16H3z', 'M9 4v16', 'M16 9l-3 3 3 3'],
    desplegar: ['M3 4h18v16H3z', 'M9 4v16', 'M13 9l3 3-3 3'],
    sube: ['M7 17L17 7', 'M9 7h8v8'],
    baja: ['M7 7l10 10', 'M17 9v8H9'],
};
</script>

<template>
    <svg
        aria-hidden="true"
        :width="tamano ?? 20"
        :height="tamano ?? 20"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        class="shrink-0"
    >
        <path v-for="d in trazos[nombre]" :key="d" :d="d" />
    </svg>
</template>
