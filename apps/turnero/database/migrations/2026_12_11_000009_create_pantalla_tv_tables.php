<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configuración de la TV (F4-D03) y multimedia (F4-D04). Equivale a tv_configs y
 * multimedia del heredado; los archivos van en storage/app/private/multimedia y se
 * sirven por una ruta (sin el enlace simbólico de storage, que falla en cPanel).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracion_tv', function (Blueprint $table) {
            $table->id();
            $table->string('aviso_mensaje', 2000);
            $table->unsignedSmallInteger('aviso_velocidad')->default(35); // segundos por vuelta
            $table->boolean('aviso_activo')->default(true);
            $table->timestamps();
        });

        Schema::create('multimedia', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('archivo'); // ruta en el disco local
            $table->enum('tipo', ['imagen', 'video']);
            $table->string('mime', 50);
            $table->unsignedInteger('orden')->default(0);
            $table->unsignedSmallInteger('duracion')->default(10); // segundos en pantalla (imágenes)
            $table->boolean('activo')->default(true);
            $table->unsignedBigInteger('tamano')->default(0); // bytes
            $table->timestamps();

            $table->index(['activo', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('multimedia');
        Schema::dropIfExists('configuracion_tv');
    }
};
