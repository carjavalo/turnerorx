<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Icono from '@/components/Icono.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import { useNotificaciones } from '@/composables/useNotificaciones';
import AsesorLayout from '@/layouts/AsesorLayout.vue';
import type { CajaElegible, CajaPropia, ServicioDelAsesor } from '@/types/catalogo';

// Estación del asesor (F4-C04). Primero se elige la caja (una sola columna de decisiones
// grandes); con caja, se ven la caja, los servicios que atiende y, en F4-Q06, la cola.
defineOptions({ layout: AsesorLayout });

const props = defineProps<{ caja: CajaPropia | null; cajas: CajaElegible[]; servicios: ServicioDelAsesor[] }>();

const page = usePage();
const { error } = useNotificaciones();
const cambiando = ref(false);
const enviando = ref<number | 'liberar' | null>(null);

const eligiendo = computed(() => props.caja === null || cambiando.value);
// La caja propia llega sin ocupante pero no cuenta como libre.
const libres = computed(() => props.cajas.filter((c) => c.ocupada_por === null && c.id !== props.caja?.id).length);
// Nombre (si no es solo "Caja N"), ubicación y hora en que la tomó, separados por «·».
const detalleCaja = computed(() => {
    const caja = props.caja;
    if (!caja) {
        return '';
    }
    const desde = caja.desde ? new Date(caja.desde).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : null;
    return [caja.nombre !== `Caja ${caja.numero_caja}` ? caja.nombre : null, caja.ubicacion, desde ? `desde las ${desde}` : null]
        .filter((parte): parte is string => Boolean(parte))
        .join(' · ');
});

function elegir(caja: CajaElegible): void {
    router.post(
        '/asesor/caja',
        { caja_id: caja.id },
        {
            preserveScroll: true,
            onStart: () => (enviando.value = caja.id),
            onFinish: () => (enviando.value = null),
            onSuccess: () => (cambiando.value = false),
            // Si otro asesor la tomó un instante antes, se avisa y la lista ya llega actualizada.
            onError: (errores) => error(Object.values(errores)[0] ?? 'No se pudo tomar la caja.'),
        },
    );
}

function liberar(): void {
    router.delete('/asesor/caja', {
        onStart: () => (enviando.value = 'liberar'),
        onFinish: () => (enviando.value = null),
    });
}
</script>

<template>
    <Head :title="caja ? `Caja ${caja.numero_caja}` : 'Elegir caja'" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
        <!-- Caja actual -->
        <section v-if="caja && !cambiando" class="flex animate-aparece flex-wrap items-center justify-between gap-6 rounded-3xl bg-huv p-7 text-white sm:p-8">
            <div class="flex flex-col gap-1">
                <p class="text-sm font-semibold tracking-widest text-white/70 uppercase">Está atendiendo en</p>
                <p class="font-display text-6xl leading-none font-bold tabular-nums">Caja {{ caja.numero_caja }}</p>
                <p v-if="detalleCaja" class="text-[15px] text-white/80">{{ detalleCaja }}</p>
            </div>
            <div class="flex flex-wrap gap-4">
                <Boton variante="secundario" @click="cambiando = true">Cambiar caja</Boton>
                <Boton variante="peligro" :cargando="enviando === 'liberar'" @click="liberar">Liberar caja</Boton>
            </div>
        </section>

        <!-- Elegir caja -->
        <section v-if="eligiendo" class="flex flex-col gap-5" aria-labelledby="t-elegir">
            <header class="flex flex-wrap items-end justify-between gap-3">
                <div class="flex flex-col gap-1">
                    <h1 id="t-elegir" class="font-display text-3xl font-bold text-huv">
                        {{ caja ? 'Cambiar de caja' : `Hola, ${page.props.auth.usuario?.nombre_completo}` }}
                    </h1>
                    <p class="text-[15px] text-tenue">
                        {{ caja ? 'Al elegir otra, la actual queda libre.' : 'Elija la caja donde va a atender. Mientras la use, nadie más podrá tomarla.' }}
                    </p>
                </div>
                <Boton v-if="caja" variante="fantasma" @click="cambiando = false">Cancelar</Boton>
            </header>

            <EstadoVacio
                v-if="cajas.length === 0"
                icono="cajas"
                titulo="No hay cajas activas"
                detalle="Pídale al administrador que cree o active las cajas de la sede."
            />

            <template v-else>
                <p class="text-sm font-semibold text-tenue">{{ libres }} {{ libres === 1 ? 'caja libre' : 'cajas libres' }} de {{ cajas.length }}</p>
                <ul class="grid gap-5 sm:grid-cols-2">
                    <li v-for="c in cajas" :key="c.id">
                        <Boton
                            :variante="caja?.id === c.id ? 'exito' : c.ocupada_por ? 'suave' : 'secundario'"
                            tamano="lg"
                            ancho
                            :deshabilitado="c.ocupada_por !== null || caja?.id === c.id || (enviando !== null && enviando !== c.id)"
                            :cargando="enviando === c.id"
                            :aria-label="c.ocupada_por ? `Caja ${c.numero_caja}, en uso por ${c.ocupada_por}` : `Elegir caja ${c.numero_caja}`"
                            @click="elegir(c)"
                        >
                            <span class="flex w-full items-center justify-between gap-4 py-2 text-left">
                                <span class="flex flex-col">
                                    <span class="font-display text-3xl leading-tight font-bold tabular-nums">Caja {{ c.numero_caja }}</span>
                                    <span class="text-sm font-medium opacity-80">
                                        {{ caja?.id === c.id ? 'Su caja actual' : c.ocupada_por ? `En uso · ${c.ocupada_por}` : (c.ubicacion ?? 'Libre') }}
                                    </span>
                                </span>
                                <Icono v-if="!c.ocupada_por && caja?.id !== c.id" nombre="check" :tamano="26" />
                            </span>
                        </Boton>
                    </li>
                </ul>
            </template>
        </section>

        <!-- Servicios y cola -->
        <template v-if="caja && !cambiando">
            <Tarjeta titulo="Servicios que atiende" :detalle="servicios.length ? 'Los turnos de estos servicios llegarán a su caja.' : undefined">
                <ul v-if="servicios.length" class="flex flex-wrap gap-2.5">
                    <li v-for="s in servicios" :key="s.id" class="flex items-center gap-2 rounded-full bg-huv-suave py-1.5 pr-4 pl-1.5 text-[15px] font-medium text-huv">
                        <code class="rounded-full bg-white px-2.5 py-0.5 font-mono text-sm font-bold">{{ s.codigo ?? '—' }}</code>
                        {{ s.grupo ? `${s.grupo} · ` : '' }}{{ s.nombre }}
                    </li>
                </ul>
                <EstadoVacio
                    v-else
                    compacto
                    tono="pausa"
                    icono="servicios"
                    titulo="Aún no tiene servicios asignados"
                    detalle="Pídale al administrador que le asigne los servicios que va a atender."
                />
            </Tarjeta>

            <Tarjeta titulo="Cola en vivo">
                <EstadoVacio compacto icono="reloj" titulo="La cola aparecerá aquí" detalle="Llamar, atender y aplazar turnos llega en la siguiente etapa." />
            </Tarjeta>
        </template>
    </div>
</template>
