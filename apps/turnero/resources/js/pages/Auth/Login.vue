<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Aviso from '@/components/Aviso.vue';
import CampoTexto from '@/components/CampoTexto.vue';

// Login (F2-03). Los errores llegan del backend: credenciales (nombre_usuario),
// bloqueo por intentos y sesión activa en otro equipo (session_active, F1-07).
const page = usePage();

const form = useForm({
    nombre_usuario: '',
    password: '',
});

const errores = computed(() => form.errors as Record<string, string | undefined>);
const sesionActiva = computed(() => errores.value.session_active);

function ingresar(): void {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Iniciar sesión" />

    <main class="grid min-h-screen lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
        <section class="relative hidden flex-col justify-between overflow-hidden bg-huv p-12 text-white lg:flex">
            <div class="relative z-10 flex flex-col gap-1">
                <span class="font-display text-2xl font-bold">TURNERORX</span>
                <span class="text-white/80">Turnero unificado</span>
            </div>
            <div class="relative z-10 flex flex-col gap-4">
                <p class="text-sm font-semibold tracking-widest text-white/75 uppercase">{{ page.props.sede.nombre }}</p>
                <h1 class="font-display text-5xl leading-tight font-bold">Hospital Universitario del Valle</h1>
                <p class="max-w-md text-lg text-white/85">“Evaristo García” E.S.E.</p>
            </div>
            <p class="relative z-10 text-sm text-white/70">Acceso para administradores y asesores.</p>
            <span aria-hidden="true" class="pointer-events-none absolute -top-24 -right-24 size-80 rounded-full bg-white/5"></span>
            <span aria-hidden="true" class="pointer-events-none absolute -top-48 -right-40 size-96 rounded-full border-[28px] border-naranja/80"></span>
        </section>

        <section class="flex items-center justify-center px-6 py-12">
            <form class="flex w-full max-w-sm animate-aparece flex-col gap-6" novalidate @submit.prevent="ingresar">
                <header class="flex flex-col gap-2">
                    <span class="font-display text-xl font-bold text-huv lg:hidden">TURNERORX · <span class="uppercase">{{ page.props.sede.codigo }}</span></span>
                    <h2 class="font-display text-4xl font-bold">Iniciar sesión</h2>
                    <p class="text-[15px] text-tenue">Use el usuario y la contraseña que le asignó el administrador.</p>
                </header>

                <Aviso v-if="page.props.aviso">{{ page.props.aviso }}</Aviso>
                <Aviso v-if="sesionActiva" tono="error">{{ sesionActiva }}</Aviso>

                <div class="flex flex-col gap-5">
                    <CampoTexto
                        v-model="form.nombre_usuario"
                        etiqueta="Usuario"
                        autocompletar="username"
                        name="nombre_usuario"
                        autocapitalize="none"
                        spellcheck="false"
                        required
                        autofocus
                        :error="form.errors.nombre_usuario"
                    />
                    <CampoTexto
                        v-model="form.password"
                        etiqueta="Contraseña"
                        tipo="password"
                        autocompletar="current-password"
                        name="password"
                        required
                        :error="form.errors.password"
                    />
                </div>

                <button
                    type="submit"
                    class="pulsable flex min-h-13 items-center justify-center gap-3 rounded-xl bg-huv text-lg font-semibold text-white transition-colors hover:bg-huv-oscuro disabled:cursor-wait disabled:opacity-80"
                    :disabled="form.processing"
                >
                    <span v-if="form.processing" aria-hidden="true" class="size-5 animate-spin rounded-full border-2 border-white/40 border-t-white"></span>
                    {{ form.processing ? 'Ingresando…' : 'Ingresar' }}
                </button>

                <p class="text-sm text-tenue">¿Olvidó su contraseña? Pídale al administrador que la cambie.</p>
            </form>
        </section>
    </main>
</template>
