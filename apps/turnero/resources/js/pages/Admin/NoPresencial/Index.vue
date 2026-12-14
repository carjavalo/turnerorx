<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Boton from '@/components/Boton.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Modal from '@/components/Modal.vue';
import Cronometro from '@/components/noPresencial/Cronometro.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import Cifra from '@/components/graficos/Cifra.vue';
import { duracion, duracionEnPalabras, hora, totalEnPalabras } from '@/lib/tiempo';
import type { SesionDelDia } from '@/types/noPresencial';

// Canal no presencial para el administrador (F4-N01, F4-N02): quién está fuera de la
// ventanilla, lo registrado hoy y la conexión del buzón de Gmail de la sede.
defineOptions({ layout: AdminLayout });

defineProps<{
    activas: SesionDelDia[];
    terminadas: SesionDelDia[];
    cifras: {
        sesiones: number;
        correos: number;
        total_segundos: number;
        asesores: number;
        correo_espera: number | null;
        correo_atencion: number | null;
        correo_resolucion: number | null;
    };
    gmail: { configurado: boolean; email: string | null; actualizado: string | null } | null;
}>();

const conectando = ref(false);
const desconectando = ref(false);
const confirmar = ref(false);

function conectar(): void {
    router.post('/admin/gmail/conectar', {}, { onStart: () => (conectando.value = true), onFinish: () => (conectando.value = false) });
}

function desconectar(): void {
    router.post('/admin/gmail/desconectar', {}, {
        onStart: () => (desconectando.value = true),
        onFinish: () => {
            desconectando.value = false;
            confirmar.value = false;
        },
    });
}
</script>

<template>
    <Head title="No presencial" />

    <div class="flex flex-col gap-6">
        <header class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Canal no presencial</h1>
            <p class="text-[15px] text-tenue">El tiempo que los asesores pasan fuera de la ventanilla atendiendo correos, llamadas y trámites.</p>
        </header>

        <Tarjeta v-if="gmail" titulo="Buzón de Gmail" detalle="Los asesores atienden los correos de este buzón (solo lectura).">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <p v-if="gmail.email" class="flex items-center gap-3 text-[17px]">
                    <span class="size-3 rounded-full bg-exito" aria-hidden="true"></span>
                    <span>Conectado a <strong>{{ gmail.email }}</strong></span>
                </p>
                <p v-else-if="gmail.configurado" class="flex items-center gap-3 text-[17px]">
                    <span class="size-3 rounded-full bg-naranja" aria-hidden="true"></span>
                    Sin conectar. Mientras tanto los asesores escriben la actividad a mano.
                </p>
                <p v-else class="max-w-2xl text-[15px] text-tenue">
                    Faltan las credenciales de Google en el <code>.env</code>: <code>GMAIL_CLIENT_ID</code>, <code>GMAIL_CLIENT_SECRET</code> y, si la dirección
                    no es la de <code>APP_URL</code>, <code>GMAIL_REDIRECT_URI</code>.
                </p>
                <div class="flex flex-wrap gap-3">
                    <Boton v-if="gmail.configurado" :variante="gmail.email ? 'secundario' : 'primario'" :cargando="conectando" @click="conectar">
                        {{ gmail.email ? 'Conectar otro buzón' : 'Conectar buzón de Gmail' }}
                    </Boton>
                    <Boton v-if="gmail.email" variante="peligro" @click="confirmar = true">Desconectar</Boton>
                </div>
            </div>
        </Tarjeta>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="flex flex-col gap-1 rounded-2xl bg-huv px-6 py-5 text-white">
                <dt class="text-sm font-semibold tracking-wide text-white/80 uppercase">Fuera ahora</dt>
                <dd class="font-display text-5xl font-bold tabular-nums">{{ activas.length }}</dd>
            </div>
            <div class="flex flex-col gap-1 superficie rounded-2xl px-6 py-5">
                <dt class="text-sm font-semibold tracking-wide text-tenue uppercase">Actividades hoy</dt>
                <dd class="font-display text-5xl font-bold text-huv tabular-nums">{{ cifras.sesiones }}</dd>
                <dd class="text-sm text-tenue">{{ cifras.correos }} por correo</dd>
            </div>
            <div class="flex flex-col gap-1 superficie rounded-2xl px-6 py-5">
                <dt class="text-sm font-semibold tracking-wide text-tenue uppercase">Tiempo total</dt>
                <dd class="font-display text-4xl leading-tight font-bold whitespace-nowrap text-huv tabular-nums">{{ totalEnPalabras(cifras.total_segundos) }}</dd>
            </div>
            <div class="flex flex-col gap-1 superficie rounded-2xl px-6 py-5">
                <dt class="text-sm font-semibold tracking-wide text-tenue uppercase">Asesores</dt>
                <dd class="font-display text-5xl font-bold text-huv tabular-nums">{{ cifras.asesores }}</dd>
            </div>
        </dl>

        <!-- Tiempos de los correos de hoy: en la bandeja, en atención y de la llegada a atendido -->
        <section v-if="cifras.correos > 0" class="flex flex-col gap-3" aria-labelledby="tiempos-correo">
            <h2 id="tiempos-correo" class="text-lg font-semibold">Correos atendidos hoy: tiempos promedio</h2>
            <dl class="grid gap-4 sm:grid-cols-3">
                <Cifra rotulo="Esperó en la bandeja" :valor="duracionEnPalabras(cifras.correo_espera)" detalle="de que llegó a que un asesor lo tomó" />
                <Cifra rotulo="Atención" :valor="duracionEnPalabras(cifras.correo_atencion)" detalle="de que lo tomó a que lo dio por atendido" />
                <Cifra rotulo="Llegada a atendido" :valor="duracionEnPalabras(cifras.correo_resolucion)" detalle="el tiempo total del correo" destacada />
            </dl>
        </section>

        <Tarjeta titulo="Fuera de la ventanilla ahora">
            <EstadoVacio v-if="activas.length === 0" compacto icono="estacion" titulo="Todos en la ventanilla" detalle="Nadie está en una actividad no presencial." />
            <ul v-else class="flex flex-col divide-y divide-[#e6ebf1]">
                <li v-for="s in activas" :key="s.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                    <strong class="w-48 truncate text-[15px]">{{ s.asesor }}</strong>
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="text-[15px] break-words">{{ s.actividad }}</span>
                        <span v-if="s.correo?.recibido" class="text-sm text-tenue">
                            Llegó a las {{ hora(s.correo.recibido) }} · esperó {{ duracionEnPalabras(s.correo.espera) }} · desde que llegó <Cronometro :desde="s.correo.recibido" />
                        </span>
                    </span>
                    <span class="font-display text-2xl font-bold text-pausa"><Cronometro :desde="s.inicio" /></span>
                </li>
            </ul>
        </Tarjeta>

        <Tarjeta titulo="Registro de hoy" :detalle="terminadas.length === 1 ? '1 actividad finalizada' : `${terminadas.length} actividades finalizadas`">
            <EstadoVacio v-if="terminadas.length === 0" compacto icono="reloj" titulo="Sin actividades" detalle="Aún nadie ha finalizado una actividad hoy." />
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-[15px]">
                    <thead class="text-sm text-tenue">
                        <tr>
                            <th class="py-2 pr-4 font-semibold">Asesor</th>
                            <th class="py-2 pr-4 font-semibold">Actividad</th>
                            <th class="py-2 pr-4 font-semibold">Horario</th>
                            <th class="py-2 pr-4 text-right font-semibold whitespace-nowrap">Esperó</th>
                            <th class="py-2 pr-4 text-right font-semibold whitespace-nowrap">Atención</th>
                            <th class="py-2 text-right font-semibold whitespace-nowrap">Llegada a atendido</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e6ebf1]">
                        <tr v-for="s in terminadas" :key="s.id">
                            <td class="py-3 pr-4 whitespace-nowrap">{{ s.asesor }}</td>
                            <td class="py-3 pr-4">{{ s.actividad }}</td>
                            <td class="py-3 pr-4 whitespace-nowrap tabular-nums">{{ hora(s.inicio) }} – {{ hora(s.fin) }}</td>
                            <td class="py-3 pr-4 text-right tabular-nums" :title="s.correo?.recibido ? `Llegó a las ${hora(s.correo.recibido)}` : undefined">
                                {{ s.correo ? duracion(s.correo.espera) : '—' }}
                            </td>
                            <td class="py-3 pr-4 text-right tabular-nums">{{ duracion(s.duracion) }}</td>
                            <td class="py-3 text-right font-semibold tabular-nums">{{ s.correo ? duracion(s.correo.resolucion) : '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Tarjeta>
    </div>

    <Modal v-if="gmail?.email" v-model="confirmar" titulo="¿Desconectar el buzón?" :descripcion="`Los asesores dejarán de ver los correos de ${gmail.email}. Lo ya registrado se conserva.`">
        <template #acciones>
            <Boton variante="fantasma" @click="confirmar = false">Cancelar</Boton>
            <Boton variante="peligro" :cargando="desconectando" @click="desconectar">Desconectar</Boton>
        </template>
    </Modal>
</template>
