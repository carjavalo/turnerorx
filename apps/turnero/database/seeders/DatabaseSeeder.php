<?php

namespace Database\Seeders;

use App\Modules\Auth\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Datos de desarrollo: un administrador y un asesor con contraseña "password".
     * Solo en entorno local; en producción los usuarios se crean desde la administración.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('DatabaseSeeder solo crea usuarios de prueba en local.');

            return;
        }

        User::factory()->administrador()->create([
            'nombre_completo' => 'Administrador de prueba',
            'nombre_usuario' => 'admin',
        ]);

        User::factory()->asesor()->create([
            'nombre_completo' => 'Asesor de prueba',
            'nombre_usuario' => 'asesor',
        ]);
    }
}
