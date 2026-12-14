<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Borrado lógico (ADR-13): usuarios, servicios, cajas, multimedia y turnos ya no se borran
 * de la base. `deleted_at` dice cuándo se eliminó (nulo = vigente) y `eliminado_por`, quién.
 * Lo eliminado se ve y se restaura desde la Papelera.
 *
 * Los turnos llevan además `vigente` (1 o nulo) dentro del índice de numeración diaria: un
 * turno eliminado deja libre su número (el reinicio de emergencia vuelve a empezar en 1) sin
 * dejar de existir. Un índice único admite varios nulos, así que solo cuenta a los vigentes.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLAS = ['users', 'servicios', 'cajas', 'multimedia', 'turnos'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->softDeletes();
                $table->foreignId('eliminado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->index('deleted_at');
            });
        }

        Schema::table('turnos', function (Blueprint $table) {
            $table->boolean('vigente')->nullable()->default(true);
        });
        // Primero el índice nuevo y después se quita el viejo: en MySQL el viejo sostiene la
        // llave foránea de servicio_origen_id y no se puede quitar mientras sea el único.
        Schema::table('turnos', function (Blueprint $table) {
            $table->unique(['servicio_origen_id', 'fecha_operacion', 'numero', 'vigente'], 'turnos_numero_vigente_unique');
        });
        Schema::table('turnos', function (Blueprint $table) {
            $table->dropUnique('turnos_numero_diario_unique');
        });
    }

    public function down(): void
    {
        Schema::table('turnos', function (Blueprint $table) {
            $table->unique(['servicio_origen_id', 'fecha_operacion', 'numero'], 'turnos_numero_diario_unique');
        });
        Schema::table('turnos', function (Blueprint $table) {
            $table->dropUnique('turnos_numero_vigente_unique');
        });
        Schema::table('turnos', function (Blueprint $table) {
            $table->dropColumn('vigente');
        });
        foreach (array_reverse(self::TABLAS) as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->dropConstrainedForeignId('eliminado_por');
                $table->dropIndex(['deleted_at']);
                $table->dropSoftDeletes();
            });
        }
    }
};
