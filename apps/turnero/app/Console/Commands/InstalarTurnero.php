<?php

namespace App\Console\Commands;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Instalación limpia (F5-05): borra todas las tablas, las crea de nuevo desde las migraciones
 * y deja un único administrador. Sin catálogo, cajas, turnos ni datos de ejemplo.
 *
 *     php artisan turnero:instalar           # pregunta antes de borrar
 *     php artisan turnero:instalar --force   # sin preguntar (obligatorio en producción)
 *
 * La clave del administrador sale de TURNERO_CLAVE_INICIAL; si no está, Turnero2026.
 * No se usa un .sql escrito a mano: las migraciones son la única fuente del esquema.
 */
#[Signature('turnero:instalar
    {--force : No pregunta. En producción es obligatorio}')]
#[Description('Borra la base, crea las tablas y deja solo el administrador inicial')]
final class InstalarTurnero extends Command
{
    public const USUARIO = 'admin';

    public function handle(): int
    {
        $conexion = DB::connection();
        $destino = "{$conexion->getDriverName()} · {$conexion->getDatabaseName()}";
        $forzado = (bool) $this->option('force');

        if (! $forzado && app()->environment('production')) {
            $this->error('En producción se exige --force: este comando borra todos los datos.');

            return self::INVALID;
        }

        $clave = (string) config('turnero.instalacion.clave');
        if (mb_strlen(trim($clave)) < 8) {
            $this->error('TURNERO_CLAVE_INICIAL debe tener al menos 8 caracteres. No se tocó nada.');

            return self::INVALID;
        }

        $this->warn("Se borrarán TODOS los datos de la base: {$destino}");
        if (! $forzado && ! $this->confirm('¿Seguro que quiere dejar la base limpia?')) {
            $this->line('Cancelado. No se tocó nada.');

            return self::FAILURE;
        }

        $migrado = $this->call('migrate:fresh', ['--force' => true]);
        if ($migrado !== self::SUCCESS) {
            $this->error('No se pudieron crear las tablas. Revise la conexión en .env.');

            return self::FAILURE;
        }

        User::query()->create([
            'nombre_completo' => 'Administrador',
            'nombre_usuario' => self::USUARIO,
            'rol' => Rol::Administrador,
            'password' => $clave,
        ]);

        $this->newLine();
        $this->info('Base lista. Entre con el usuario «'.self::USUARIO.'» y la clave inicial.');
        $this->line('Cambie la clave apenas entre si es un servidor real.');
        $this->line('Los archivos subidos (videos e imágenes de la TV) no se borran del disco.');

        return self::SUCCESS;
    }
}
