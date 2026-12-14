<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Servicios que atiende cada asesor (F4-C05). Mismo nombre y forma que el heredado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_servicio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('servicio_id')->constrained('servicios')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'servicio_id']);
            $table->index('servicio_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_servicio');
    }
};
