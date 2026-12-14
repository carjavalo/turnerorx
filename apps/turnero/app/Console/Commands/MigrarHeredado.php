<?php

namespace App\Console\Commands;

use App\Console\Migracion\MigradorHeredado;
use App\Console\Migracion\SimulacionTerminada;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Migración desde UBA o Fisiatría (F5-04). Ver MigradorHeredado.
 *
 *     php artisan turnero:migrar-heredado --origen=uba --simular   # ensayo: no guarda nada
 *     php artisan turnero:migrar-heredado --origen=uba             # migra (se puede repetir)
 */
#[Signature('turnero:migrar-heredado
    {--origen=heredado : Nombre corto del sistema de origen (uba, fisiatria); separa las equivalencias}
    {--conexion=heredado : Conexión de config/database.php con la base heredada}
    {--simular : Hace todo dentro de una transacción y la deshace al final}')]
#[Description('Copia usuarios, catálogo, cajas, turnos, historial y canal no presencial del sistema heredado')]
final class MigrarHeredado extends Command
{
    private const MAX_AVISOS = 50;

    public function handle(MigradorHeredado $migrador): int
    {
        $origen = (string) $this->option('origen');
        $conexion = (string) $this->option('conexion');
        if (preg_match('/^[a-z0-9_-]{1,20}$/', $origen) !== 1) {
            $this->error('El origen solo admite minúsculas, números, guion y guion bajo (hasta 20).');

            return self::INVALID;
        }

        try {
            DB::connection($conexion)->getPdo();
        } catch (Throwable) {
            $this->error("No se pudo abrir la conexión «{$conexion}». Revise HEREDADO_DB_* en .env.");

            return self::FAILURE;
        }

        $simular = (bool) $this->option('simular');
        /** @var array{conteo: array<string, array<string, int>>, avisos: list<string>}|null $resultado */
        $resultado = null;
        try {
            DB::transaction(function () use ($migrador, $conexion, $origen, $simular, &$resultado): void {
                $resultado = $migrador->migrar($conexion, $origen);
                if ($simular) {
                    throw new SimulacionTerminada;
                }
            });
        } catch (SimulacionTerminada) {
            // Ensayo: se deshizo a propósito.
        }

        if ($resultado === null) {
            $this->error('La migración no terminó.');

            return self::FAILURE;
        }

        $this->line($simular ? '<comment>Ensayo: no se guardó nada.</comment>' : '<info>Migración terminada.</info>');
        $this->table(
            ['Tabla', 'Nuevos', 'Ya estaban', 'Actualizados', 'Omitidos', 'Transferencias unidas'],
            collect($resultado['conteo'])->map(fn (array $c, string $tabla) => [
                $tabla, $c['nuevos'], $c['existentes'], $c['actualizados'], $c['omitidos'], $c['transferencias'],
            ])->values()->all(),
        );

        $avisos = $resultado['avisos'];
        if ($avisos !== []) {
            $this->warn(count($avisos).' avisos:');
            foreach (array_slice($avisos, 0, self::MAX_AVISOS) as $aviso) {
                $this->line("  - {$aviso}");
            }
            if (count($avisos) > self::MAX_AVISOS) {
                $this->line('  … y '.(count($avisos) - self::MAX_AVISOS).' más.');
            }
        }

        return self::SUCCESS;
    }
}
