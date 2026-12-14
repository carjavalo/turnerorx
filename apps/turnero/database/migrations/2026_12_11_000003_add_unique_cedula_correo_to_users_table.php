<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cédula y correo son opcionales pero, si se escriben, no se repiten (F4-C02). El heredado
 * solo lo validaba en el formulario; aquí también lo garantiza la base (varios NULL sí caben).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unique('cedula');
            $table->unique('correo_electronico');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['cedula']);
            $table->dropUnique(['correo_electronico']);
        });
    }
};
