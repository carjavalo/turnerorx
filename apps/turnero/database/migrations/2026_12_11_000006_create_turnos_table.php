<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turnos (F4-Q01). Conserva los nombres del heredado (ADR-10) y añade:
 * - servicio_origen_id: servicio cuya secuencia emitió el número. No cambia al transferir.
 * - fecha_operacion: día operativo (America/Bogota) al que pertenece la numeración.
 * - orden_cola: posición en la cola del servicio actual; al emitir es igual al número y
 *   al transferir permite ponerlo primero o último (P-02).
 *
 * codigo es el código del servicio al emitir ("AC", como el heredado); el ticket muestra
 * codigo-numero ("AC-007", Turno::codigo_completo).
 *
 * Cada ticket es una sola fila: código y número son inmutables y únicos por servicio de
 * origen y día. Al transferir (F4-Q11) se mueve el mismo turno; la atención en el
 * servicio de origen queda en turno_historial.
 *
 * Las claves foráneas impiden borrar servicios, cajas o usuarios con turnos (el heredado
 * los borraba en cascada o dejaba el turno sin asesor).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turnos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20); // código del servicio al emitir
            $table->unsignedInteger('numero');
            $table->foreignId('servicio_id')->constrained('servicios')->restrictOnDelete();
            $table->foreignId('servicio_origen_id')->constrained('servicios')->restrictOnDelete();
            $table->date('fecha_operacion');
            $table->integer('orden_cola');
            $table->foreignId('caja_id')->nullable()->constrained('cajas')->restrictOnDelete();
            $table->foreignId('asesor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('estado', ['pendiente', 'llamado', 'atendido', 'aplazado', 'cancelado'])->default('pendiente');
            // 1-5 como el heredado; desde 4 es prioritario (TURNERORX emite 3 o 5).
            $table->unsignedTinyInteger('prioridad')->default(3);
            $table->timestamp('fecha_creacion');
            $table->timestamp('fecha_llamado')->nullable();
            $table->timestamp('fecha_atencion')->nullable();
            $table->timestamp('fecha_finalizacion')->nullable();
            // Segundos desde el llamado hasta atender o aplazar.
            $table->unsignedInteger('duracion_atencion')->nullable();
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->unique(['servicio_origen_id', 'fecha_operacion', 'numero'], 'turnos_numero_diario_unique');
            $table->index(['servicio_id', 'fecha_operacion', 'estado', 'orden_cola'], 'turnos_cola_index');
            $table->index(['fecha_operacion', 'estado', 'fecha_llamado'], 'turnos_llamados_index');
            $table->index(['asesor_id', 'fecha_operacion'], 'turnos_asesor_index');
            $table->index(['caja_id', 'estado'], 'turnos_caja_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turnos');
    }
};
