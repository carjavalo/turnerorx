<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitudes de soporte (F4-A03). El heredado solo las escribía en laravel.log, donde
 * se perdían con la rotación; aquí quedan en la base con su estado y respuesta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_soporte', function (Blueprint $table) {
            $table->id();
            // Borrar al usuario no borra lo que reportó.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 30);
            $table->string('prioridad', 20);
            $table->string('asunto');
            $table->text('descripcion');
            $table->text('pasos_reproducir')->nullable();
            $table->text('comportamiento_esperado')->nullable();
            $table->string('estado', 20)->default('abierta');
            $table->text('respuesta')->nullable();
            $table->timestamp('resuelta_en')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_soporte');
    }
};
