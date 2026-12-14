<?php

namespace App\Console\Commands;

use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Voice\Services\AudiosVoz;
use App\Modules\Voice\Services\SecuenciaVoz;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Revisa que existan los audios para anunciar cada código de servicio, los números de
 * turno hasta --hasta y el número de cada caja (F4-V01). Sale con error si falta alguno,
 * para correrlo antes de un despliegue. El panel de voz (F4-V03) hace la misma revisión.
 */
#[Signature('voz:validar {--hasta=300 : Número de turno más alto que se espera en un día}')]
#[Description('Revisa que estén los audios .mp3 para anunciar todos los turnos y cajas')]
final class ValidarAudiosVoz extends Command
{
    public function handle(AudiosVoz $audios): int
    {
        $hasta = max(1, (int) $this->option('hasta'));
        /** @var list<string> $codigos */
        $codigos = Servicio::query()->where('estado', EstadoServicio::Activo->value)->whereNotNull('codigo')->pluck('codigo')->unique()->values()->all();
        /** @var list<int> $cajas */
        $cajas = Caja::query()->pluck('numero_caja')->map(fn ($n): int => (int) $n)->values()->all();

        $faltantes = $audios->faltantes($codigos, $cajas, $hasta);

        $this->line('Códigos revisados: '.count($codigos)." · turnos 1 a {$hasta} · cajas: ".implode(', ', $cajas ?: [1]));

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
