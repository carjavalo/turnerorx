<?php

namespace App\Modules\Reporting\Support;

use Illuminate\Support\Carbon;

/**
 * Rango de días y filtros de un reporte (F4-R01). Sin servicios ni asesores, cuenta todo
 * (el heredado obligaba a elegir al menos uno).
 */
final readonly class FiltroReporte
{
    public const MAX_DIAS = 366;

    /**
     * @param  list<int>  $servicios
     * @param  list<int>  $asesores
     */
    public function __construct(
        public Carbon $desde,
        public Carbon $hasta,
        public array $servicios = [],
        public array $asesores = [],
    ) {}

    public static function hoy(): self
    {
        return new self(Carbon::today(), Carbon::today());
    }

    /**
     * @return list<string> los días del rango, en Y-m-d
     */
    public function dias(): array
    {
        $dias = [];
        for ($d = $this->desde->copy(); $d->lte($this->hasta); $d->addDay()) {
            $dias[] = $d->toDateString();
        }

        return $dias;
    }
}
