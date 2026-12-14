<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ocupación de la caja por un asesor (F4-C04), con los nombres del heredado.
 * La ocupación vale mientras siga viva la sesión que la tomó (session_id = users.session_id
 * y actividad humana en los últimos 15 min): no hace falta una tarea que limpie cajas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cajas', function (Blueprint $table) {
            $table->foreignId('asesor_activo_id')->nullable()->after('estado')->constrained('users')->nullOnDelete();
            $table->string('session_id')->nullable()->after('asesor_activo_id');
            $table->timestamp('fecha_asignacion')->nullable()->after('session_id');
            $table->ipAddress('ip_asesor')->nullable()->after('fecha_asignacion');
        });
    }

    public function down(): void
    {
        Schema::table('cajas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('asesor_activo_id');
            $table->dropColumn(['session_id', 'fecha_asignacion', 'ip_asesor']);
        });
    }
};
