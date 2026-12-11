<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cajas o ventanillas (F4-C03). La ocupación por un asesor (asesor_activo_id, session_id,
 * fecha_asignacion) llega con F4-C04.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            // El nombre se puede repetir (el heredado quitó el unique); el número no.
            $table->string('nombre');
            $table->string('descripcion', 500)->nullable();
            $table->enum('estado', ['activa', 'inactiva'])->default('activa');
            $table->string('ubicacion')->nullable();
            // Es lo que anuncia la voz y muestra la TV ("Caja 3").
            $table->unsignedInteger('numero_caja')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cajas');
    }
};
