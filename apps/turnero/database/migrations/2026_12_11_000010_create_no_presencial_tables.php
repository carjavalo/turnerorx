<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canal no presencial (F4-N01 a F4-N03).
 *
 * Una sola tabla de sesiones: la abierta tiene `fin` nulo (el heredado la guardaba en
 * `users` y la pasaba al historial al terminar). `gmail_message_id` es único, así que un
 * correo no lo toman dos asesores ni se atiende dos veces. La duración va en segundos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sesiones_no_presenciales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('actividad');
            $table->timestamp('inicio');
            $table->timestamp('fin')->nullable();
            $table->unsignedInteger('duracion_segundos')->nullable();
            $table->string('gmail_message_id', 128)->nullable()->unique();
            $table->string('remitente')->nullable();
            $table->string('asunto')->nullable();
            $table->timestamp('fecha_recepcion_correo')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'fin']);
            $table->index('inicio');
        });

        Schema::create('gmail_conexiones', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('expires_at')->nullable();
            $table->string('scope')->nullable();
            $table->foreignId('conectado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gmail_conexiones');
        Schema::dropIfExists('sesiones_no_presenciales');
    }
};
