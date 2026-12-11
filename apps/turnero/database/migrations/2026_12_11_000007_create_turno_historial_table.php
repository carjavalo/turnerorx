<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de turnos (F4-Q01): una copia del turno cada vez que se crea, cambia o se
 * elimina, como en el heredado (mismas columnas y tipo_backup). Sobrevive al reinicio de
 * emergencia y es la fuente de reportes y estadísticas (quién atendió qué y cuándo).
 *
 * Diferencias con el heredado: borrar un servicio no borra su historial (allá era en
 * cascada) y se añaden fecha_operacion, servicio_origen_id y fecha_finalizacion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turno_historial', function (Blueprint $table) {
            $table->id();
            // Sin clave foránea: el turno puede haberse eliminado y su historial se conserva.
            $table->unsignedBigInteger('turno_original_id')->nullable();
            $table->string('codigo', 20);
            $table->unsignedInteger('numero');
            $table->foreignId('servicio_id')->constrained('servicios')->restrictOnDelete();
            $table->foreignId('servicio_origen_id')->nullable()->constrained('servicios')->restrictOnDelete();
            $table->date('fecha_operacion');
            $table->foreignId('caja_id')->nullable()->constrained('cajas')->restrictOnDelete();
            $table->foreignId('asesor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('estado', ['pendiente', 'llamado', 'atendido', 'aplazado', 'cancelado'])->default('pendiente');
            $table->unsignedTinyInteger('prioridad')->default(3);
            $table->timestamp('fecha_creacion');
            $table->timestamp('fecha_llamado')->nullable();
            $table->timestamp('fecha_atencion')->nullable();
            $table->timestamp('fecha_finalizacion')->nullable();
            $table->unsignedInteger('duracion_atencion')->nullable();
            $table->text('observaciones')->nullable();

            $table->timestamp('fecha_backup')->useCurrent();
            $table->enum('tipo_backup', ['creacion', 'actualizacion', 'eliminacion'])->default('creacion');
            // Qué cambió: {"cambios": {...}, "valores_anteriores": {...}} (como el heredado).
            $table->json('datos_adicionales')->nullable();
            $table->timestamps();

            $table->index('turno_original_id', 'turno_historial_turno_index');
            $table->index(['fecha_operacion', 'estado'], 'turno_historial_dia_index');
            $table->index(['servicio_id', 'fecha_operacion'], 'turno_historial_servicio_index');
            $table->index(['asesor_id', 'fecha_operacion'], 'turno_historial_asesor_index');
            $table->index(['caja_id', 'fecha_operacion'], 'turno_historial_caja_index');
            $table->index('tipo_backup', 'turno_historial_tipo_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turno_historial');
    }
};
