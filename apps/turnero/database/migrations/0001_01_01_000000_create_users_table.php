<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuarios con el esquema heredado de UBA/Fisiatría (ADR-10), sin las columnas
 * genéricas de Laravel que nunca se usaron (name, email, email_verified_at).
 * Diferencia con el heredado: nombre_usuario es obligatorio y único (F5-04 debe
 * resolver nulos o duplicados al migrar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_completo');
            $table->string('correo_electronico')->nullable();
            $table->enum('rol', ['Administrador', 'Asesor'])->default('Asesor');
            $table->string('cedula')->nullable();
            $table->string('nombre_usuario')->unique();
            $table->string('password');
            $table->rememberToken();
            // Sesión única (F0-04, F1-07).
            $table->string('session_id')->nullable();
            $table->timestamp('session_start')->nullable();
            $table->timestamp('last_activity')->nullable();
            $table->ipAddress('last_ip')->nullable();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
