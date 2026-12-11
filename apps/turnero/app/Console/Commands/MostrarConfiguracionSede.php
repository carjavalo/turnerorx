<?php

namespace App\Console\Commands;

use App\Shared\Features\FeatureFlags;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Muestra la configuración por sede (F5-03, ADR-06) y sale con error si algo encendido
 * está incompleto, para revisarlo antes de cada despliegue.
 */
#[Signature('turnero:configuracion')]
#[Description('Muestra la sede, sus banderas y tiempos, y avisa lo que falta configurar')]
final class MostrarConfiguracionSede extends Command
{
    /**
     * Banderas de cada sede tal como trabajaba su sistema heredado (ADR-10).
     *
     * @var array<string, array<string, bool>>
     */
    private const PERFILES = [
        'UBA' => ['transfer' => true, 'recall' => true, 'general_queue' => false, 'gmail_inbox' => false],
        'Fisiatría' => ['transfer' => false, 'recall' => false, 'general_queue' => true, 'gmail_inbox' => true],
        'sin capacidades opcionales' => ['transfer' => false, 'recall' => false, 'general_queue' => false, 'gmail_inbox' => false],
    ];

    /** @var array<string, string> */
    private const NOMBRES = [
        'transfer' => 'Transferir turno (UBA)',
        'recall' => 'Rellamar turno (UBA)',
        'general_queue' => 'Cola general (Fisiatría)',
        'gmail_inbox' => 'Bandeja de Gmail (Fisiatría)',
    ];

    public function handle(FeatureFlags $features): int
    {
        $banderas = $features->all();
        $sede = (string) config('turnero.sede.nombre').' ('.(string) config('turnero.sede.codigo').')';
        $perfil = array_search($banderas, self::PERFILES, true);

        $this->line("Sede: <info>{$sede}</info>");
        $this->line('Perfil: '.($perfil === false ? 'personalizado' : $perfil));
        $this->table(
            ['Capacidad', 'Bandera', 'Estado'],
            collect($banderas)->map(fn (bool $activa, string $clave) => [
                self::NOMBRES[$clave] ?? $clave,
                'TURNERO_FEATURE_'.strtoupper($clave),
                $activa ? 'encendida' : 'apagada',
            ])->values()->all(),
        );
        $this->table(['Ajuste', 'Valor'], [
            ['Cierre de sesión por inactividad', config('turnero.timeouts.session_minutes').' min'],
            ['Liberación de caja por inactividad', config('turnero.timeouts.caja_minutes').' min'],
            ['Consulta de la TV', config('turnero.polling.tv_seconds').' s'],
            ['Consulta del asesor', config('turnero.polling.asesor_seconds').' s'],
            ['Consulta del celular', config('turnero.polling.movil_seconds').' s'],
            ['Kiosko imprime el ticket', config('turnero.kiosko.imprimir') ? 'sí' : 'no'],
        ]);

        $faltas = $this->faltas($banderas);
        foreach ($faltas as $falta) {
            $this->error($falta);
        }
        if ($faltas === []) {
            $this->info('Configuración completa.');
        }

        return $faltas === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, bool>  $banderas
     * @return list<string>
     */
    private function faltas(array $banderas): array
    {
        $faltas = [];
        if (blank(config('app.key'))) {
            $faltas[] = 'Falta APP_KEY: corra php artisan key:generate.';
        }
        if (app()->isProduction() && (bool) config('app.debug')) {
            $faltas[] = 'APP_DEBUG está encendido en producción: muestra detalles internos ante un error.';
        }
        if (preg_match('/^[a-z0-9_-]{1,20}$/', (string) config('turnero.sede.codigo')) !== 1) {
            $faltas[] = 'TURNERO_SEDE debe ser un código corto en minúsculas (uba, fisiatria).';
        }
        if ($banderas['gmail_inbox'] ?? false) {
            foreach (['client_id' => 'GMAIL_CLIENT_ID', 'client_secret' => 'GMAIL_CLIENT_SECRET', 'redirect_uri' => 'GMAIL_REDIRECT_URI'] as $clave => $variable) {
                if (blank(config("services.gmail.{$clave}"))) {
                    $faltas[] = "La bandeja de Gmail está encendida pero falta {$variable}.";
                }
            }
        }

        return $faltas;
    }
}
