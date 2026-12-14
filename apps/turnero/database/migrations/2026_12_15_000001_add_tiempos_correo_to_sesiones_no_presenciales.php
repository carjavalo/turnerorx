<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tiempos de atención de un correo del canal no presencial, en segundos:
 *
 * - `espera_segundos`: desde que el correo llegó a la bandeja (`fecha_recepcion_correo`,
 *   la hora en que Gmail lo recibió) hasta que un asesor lo tomó (`inicio`).
 * - `duracion_segundos` (ya existía): desde que lo tomó hasta que lo dio por atendido.
 * - `resolucion_segundos`: desde que llegó hasta que quedó atendido (`fin`).
 *
 * Se guardan al tomar y al finalizar para que los reportes sumen y promedien sin
 * recalcular fechas. Las sesiones que ya existían se completan aquí.
 *
 * Corrige además la hora de llegada que guardó esta aplicación: venía de Gmail en UTC y se
 * guardaba sin pasarla a la hora de la sede, así que quedaba corrida (5 horas en Bogotá). Las
 * sesiones traídas de los sistemas heredados (las que están en `migracion_heredada`) no se
 * tocan: guardaron la hora a su manera.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sesiones_no_presenciales', function (Blueprint $table) {
            $table->unsignedInteger('espera_segundos')->nullable()->after('duracion_segundos');
            $table->unsignedInteger('resolucion_segundos')->nullable()->after('espera_segundos');
        });

        $zona = (string) config('app.timezone');
        $heredadas = Schema::hasTable('migracion_heredada')
            ? DB::table('migracion_heredada')->where('tabla', 'canal_no_presencial')->pluck('id_nuevo')->flip()
            : collect();

        DB::table('sesiones_no_presenciales')
            ->whereNotNull('fecha_recepcion_correo')
            ->orderBy('id')
            ->select(['id', 'fecha_recepcion_correo', 'inicio', 'fin'])
            ->chunkById(500, function ($sesiones) use ($zona, $heredadas): void {
                foreach ($sesiones as $s) {
                    $heredada = $heredadas->has($s->id);
                    $recibido = $heredada
                        ? Carbon::parse($s->fecha_recepcion_correo, $zona)
                        : Carbon::parse($s->fecha_recepcion_correo, 'UTC')->setTimezone($zona);
                    DB::table('sesiones_no_presenciales')->where('id', $s->id)->update([
                        'fecha_recepcion_correo' => $recibido->format('Y-m-d H:i:s'),
                        'espera_segundos' => max(0, (int) $recibido->diffInSeconds(Carbon::parse($s->inicio, $zona), false)),
                        'resolucion_segundos' => $s->fin === null ? null : max(0, (int) $recibido->diffInSeconds(Carbon::parse($s->fin, $zona), false)),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('sesiones_no_presenciales', function (Blueprint $table) {
            $table->dropColumn(['espera_segundos', 'resolucion_segundos']);
        });
    }
};
