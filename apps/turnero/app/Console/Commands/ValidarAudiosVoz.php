<?php

namespace App\Console\Commands;

use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Voice\Services\SecuenciaVoz;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Revisa que existan los audios para anunciar cada código de servicio, los números de
 * turno hasta --hasta y el número de cada caja (F4-V01). Sale con error si falta alguno,
 * para correrlo antes de un despliegue.
 */
#[Signature('voz:validar {--hasta=300 : Número de turno más alto que se espera en un día}')]
#[Description('Revisa que estén los audios .mp3 para anunciar todos los turnos y cajas')]
final class ValidarAudiosVoz extends Command
{
    public function handle(SecuenciaVoz $voz): int
    {
        $hasta = max(1, (int) $this->option('hasta'));
        $codigos = Servicio::query()->where('estado', EstadoServicio::Activo->value)->whereNotNull('codigo')->pluck('codigo')->unique()->values();
        $cajas = Caja::query()->pluck('numero_caja')->map(fn ($n): int => (int) $n)->all() ?: [1];

        $faltantes = [];
        foreach ($codigos as $codigo) {
            foreach (range(1, $hasta) as $numero) {
                array_push($faltantes, ...$voz->faltantes((string) $codigo, $numero, $cajas[0]));
            }
        }
        foreach ($cajas as $caja) {
            array_push($faltantes, ...$voz->faltantes((string) ($codigos->first() ?? 'A'), 1, $caja));
        }
        $faltantes = array_values(array_unique($faltantes));
        sort($faltantes, SORT_NATURAL);

        $this->line("Códigos revisados: {$codigos->count()} · turnos 1 a {$hasta} · cajas: ".implode(', ', $cajas));

        if ($faltantes === []) {
            $this->info('Están todos los audios.');

            return self::SUCCESS;
        }

        $this->error('Faltan '.count($faltantes).' audios en public/'.SecuenciaVoz::CARPETA.':');
        foreach ($faltantes as $archivo) {
            $this->line("  - {$archivo}");
        }

        return self::FAILURE;
    }
}
