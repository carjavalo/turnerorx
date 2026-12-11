<?php

namespace Database\Seeders;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Enums\NivelServicio;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Datos de desarrollo: un administrador y un asesor con contraseña "password", y un
     * catálogo de ejemplo (genérico, no datos reales de ninguna sede, ADR-11).
     * Solo en entorno local; en producción los usuarios se crean desde la administración.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('DatabaseSeeder solo crea usuarios de prueba en local.');

            return;
        }

        // Se puede correr de nuevo sobre una base con datos: solo crea lo que falta.
        if (! User::query()->where('nombre_usuario', 'admin')->exists()) {
            User::factory()->administrador()->create([
                'nombre_completo' => 'Administrador de prueba',
                'nombre_usuario' => 'admin',
            ]);
        }

        if (! User::query()->where('nombre_usuario', 'asesor')->exists()) {
            User::factory()->asesor()->create([
                'nombre_completo' => 'Asesor de prueba',
                'nombre_usuario' => 'asesor',
            ]);
        }

        if (Servicio::query()->exists() || Caja::query()->exists()) {
            return;
        }

        $citas = Servicio::factory()->create(['nombre' => 'Citas', 'codigo' => null, 'orden' => 1]);
        Servicio::factory()->create(['nombre' => 'Asignación de citas', 'codigo' => 'AC', 'nivel' => NivelServicio::Subservicio, 'servicio_padre_id' => $citas->id, 'orden' => 1, 'requiere_priorizacion' => true]);
        Servicio::factory()->create(['nombre' => 'Cancelación de citas', 'codigo' => 'CC', 'nivel' => NivelServicio::Subservicio, 'servicio_padre_id' => $citas->id, 'orden' => 2]);
        Servicio::factory()->create(['nombre' => 'Facturación', 'codigo' => 'F', 'orden' => 2, 'requiere_priorizacion' => true]);
        Servicio::factory()->create(['nombre' => 'Información', 'codigo' => 'I', 'orden' => 3]);

        foreach ([1, 2, 3] as $numero) {
            Caja::factory()->create(['numero_caja' => $numero, 'nombre' => "Caja {$numero}"]);
        }
    }
}
