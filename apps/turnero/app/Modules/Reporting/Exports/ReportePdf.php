<?php

namespace App\Modules\Reporting\Exports;

use App\Modules\Reporting\Services\DetalleTurnos;
use App\Modules\Reporting\Services\MetricasTurnos;
use App\Modules\Reporting\Support\FiltroReporte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/**
 * Reporte en PDF (F4-R03), como la vista `admin.reportes.pdf` de UBA: resumen, por día,
 * por servicio, por asesor, canal no presencial y los primeros turnos del detalle (el
 * detalle completo va en el Excel; un PDF de miles de filas no se lee ni se imprime).
 */
final class ReportePdf
{
    public const MAX_DETALLE = 300;

    public function __construct(
        private readonly MetricasTurnos $metricas,
        private readonly DetalleTurnos $detalle,
    ) {}

    /**
     * @param  array<string, string>  $filtrosLegibles
     */
    public function generar(FiltroReporte $filtro, array $filtrosLegibles): string
    {
        $metricas = $this->metricas->calcular($filtro);

        return Pdf::loadView('reportes.pdf', [
            'sede' => (string) config('turnero.sede.nombre'),
            'desde' => $filtro->desde,
            'hasta' => $filtro->hasta,
            'filtros' => $filtrosLegibles,
            'generado' => Carbon::now(),
            'm' => $metricas,
            'turnos' => $this->detalle->filas($filtro, self::MAX_DETALLE)->all(),
            'maxDetalle' => self::MAX_DETALLE,
        ])
            // Solo los caracteres usados de la fuente: el PDF pesa decenas de KB y no casi 1 MB.
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper('a4', 'landscape')
            ->output();
    }

    /**
     * 75 → «1:15»; 3725 → «1:02:05»; null → «—».
     */
    public static function duracion(?int $segundos): string
    {
        if ($segundos === null) {
            return '—';
        }
        $h = intdiv($segundos, 3600);
        $m = intdiv($segundos % 3600, 60);
        $s = str_pad((string) ($segundos % 60), 2, '0', STR_PAD_LEFT);

        return $h > 0 ? sprintf('%d:%02d:%s', $h, $m, $s) : "{$m}:{$s}";
    }
}
