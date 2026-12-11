<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Servicios de dos niveles (F4-C01). Conserva los nombres del heredado (ADR-09, punto 6)
 * para que la migración de datos (F5-04) sea una copia casi directa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servicios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('descripcion', 500)->nullable();
            $table->enum('nivel', ['servicio', 'subservicio'])->default('servicio');
            // Sin cascada: un servicio con subservicios no se puede eliminar (regla de la acción).
            $table->foreignId('servicio_padre_id')->nullable()->constrained('servicios')->restrictOnDelete();
            $table->enum('estado', ['activo', 'inactivo'])->default('activo');
            // Prefijo del turno (CP-001). Nulo en servicios que solo agrupan subservicios.
            $table->string('codigo', 10)->nullable()->unique();
            $table->unsignedInteger('orden')->default(0);
            // Los turnos de este servicio no se muestran en la TV ni se llaman.
            $table->boolean('ocultar_turno')->default(false);
            // El kiosko pregunta si el turno es prioritario.
            $table->boolean('requiere_priorizacion')->default(false);
            $table->timestamps();

            $table->index(['nivel', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('servicios');
    }
};
