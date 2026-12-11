<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eventos de llamado (P-06, ADR-03): una fila por cada vez que un turno se anuncia
 * (llamar, volver a llamar, rellamar). El id incremental es lo que la TV usa para no
 * repetir anuncios; el heredado dependía de fecha_llamado.
 * Guarda el código y la caja tal como se anunciaron, así sobrevive al reinicio del día.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('turno_llamados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('turno_id')->nullable()->constrained('turnos')->nullOnDelete();
            $table->foreignId('servicio_id')->constrained('servicios')->restrictOnDelete();
            $table->foreignId('caja_id')->constrained('cajas')->restrictOnDelete();
            $table->string('codigo', 30); // codigo_completo anunciado, p. ej. AC-007
            $table->unsignedInteger('numero_caja');
            $table->enum('tipo', ['llamado', 'volver_a_llamar', 'rellamado']);
            $table->date('fecha_operacion');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['fecha_operacion', 'id'], 'turno_llamados_dia_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turno_llamados');
    }
};
