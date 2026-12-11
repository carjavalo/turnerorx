<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equivalencias de la migración desde el sistema heredado (F5-04): qué fila nueva salió
 * de cada fila vieja. Hace la migración idempotente (volver a correrla no duplica) sin
 * agregar columnas a las tablas del dominio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migracion_heredada', function (Blueprint $table) {
            $table->id();
            $table->string('origen', 20);
            $table->string('tabla', 40);
            $table->unsignedBigInteger('id_heredado');
            $table->unsignedBigInteger('id_nuevo');
            $table->timestamps();

            $table->unique(['origen', 'tabla', 'id_heredado']);
            $table->index(['tabla', 'id_nuevo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migracion_heredada');
    }
};
