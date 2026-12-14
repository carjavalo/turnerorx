<?php

namespace App\Modules\Reporting\Exports;

use App\Modules\Reporting\Services\DetalleTurnos;
use App\Modules\Reporting\Services\MetricasTurnos;
use App\Modules\Reporting\Support\FiltroReporte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/**
 * Reporte en PDF (F4-R03), como la vista `admin.reportes.pdf` de UBA: resumen, los mismos
 * gráficos de la página de reportes (GraficosPdf), por servicio, por asesor, canal no
 * presencial con los tiempos de los correos, por día y los primeros turnos del detalle (el
 * detalle completo va en el Excel; un PDF de miles de filas no se lee ni se imprime).
 */
final class ReportePdf
{
    public const MAX_DETALLE = 300;

    /** Correos del canal no presencial en el correo por correo (los más recientes). */
    public const MAX_CORREOS = 200;

    public function __construct(
        private readonly MetricasTurnos $metricas,
        private readonly DetalleTurnos $detalle,
    ) {}

    /**
     * @param  array<string, string>  $filtrosLegibles
     */
    public function generar(FiltroReporte $filtro, array $filtrosLegibles): string
    {
        $metricas = $this->metricas->calcular($filtro, maxCorreos: self::MAX_CORREOS);

        return Pdf::loadView('reportes.pdf', [
            'sede' => (string) config('turnero.sede.nombre'),
            'desde' => $filtro->desde,
            'hasta' => $filtro->hasta,
            'filtros' => $filtrosLegibles,
            'generado' => Carbon::now(),
            'm' => $metricas,
            'turnos' => $this->detalle->filas($filtro, self::MAX_DETALLE)->all(),
            'graficos' => $this->graficos($metricas),
            'maxDetalle' => self::MAX_DETALLE,
        ])
            // Solo los caracteres usados de la fuente: el PDF pesa decenas de KB y no casi 1 MB.
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper('a4', 'landscape')
            ->output();
    }

    /**
     * Lo que necesita la vista para cada gráfico: la imagen y sus rótulos, ya calculados.
     *
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    private function graficos(array $m): array
    {
        $r = $m['resumen'];
        $dias = $m['por_dia'];
        $pasoDias = GraficosPdf::paso(count($dias));

        // Horas con turnos; con menos de tres se agrega una vacía a cada lado (como en la página).
        $conteo = array_column(array_filter($m['por_hora'], fn ($h) => $h['total'] > 0), 'total', 'hora');
        $horas = [];
        if ($conteo !== []) {
            $corto = count($conteo) < 3;
            $horas = range(max(0, min(array_keys($conteo)) - ($corto ? 1 : 0)), min(23, max(array_keys($conteo)) + ($corto ? 1 : 0)));
        }
        $pico = $conteo === [] ? null : array_search(max($conteo), $conteo, true);

        $semana = array_column($m['por_dia_semana'], 'total');

        return [
            'dias' => [
                'imagen' => GraficosPdf::linea([
                    ['nombre' => 'Sacados', 'valores' => array_column($dias, 'total')],
                    ['nombre' => 'Atendidos', 'valores' => array_column($dias, 'atendidos')],
                ]),
                'rotulos' => array_map(fn (array $d, int $i) => $i % $pasoDias === 0 ? Carbon::parse($d['dia'])->format('j/n') : '', $dias, array_keys($dias)),
                'maximo' => max([0, ...array_column($dias, 'total')]),
                'series' => [['Sacados', GraficosPdf::color(0)], ['Atendidos', GraficosPdf::color(1)]],
            ],
            'horas' => [
                'imagen' => $horas === [] ? null : GraficosPdf::linea([['nombre' => 'Turnos', 'valores' => array_map(fn (int $h) => (int) ($conteo[$h] ?? 0), $horas)]], 1000, 230),
                'rotulos' => array_map(fn (int $h) => "{$h}h", $horas),
                'maximo' => $conteo === [] ? 0 : max($conteo),
                'pico' => $pico === null ? null : ['hora' => (int) $pico, 'total' => (int) $conteo[$pico]],
            ],
            'semana' => [
                'imagen' => GraficosPdf::barras($semana, 600, 150),
                'rotulos' => ['lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'],
                'valores' => $semana,
            ],
            'resultado' => $this->dona([
                ['etiqueta' => 'Atendidos', 'valor' => $r['atendidos']],
                ['etiqueta' => 'Cancelados', 'valor' => $r['cancelados']],
                ['etiqueta' => 'Quedaron sin atender', 'valor' => $r['en_espera']],
                ['etiqueta' => 'En atención', 'valor' => $r['en_atencion']],
                ['etiqueta' => 'Aplazados u otros', 'valor' => max(0, $r['total'] - $r['atendidos'] - $r['cancelados'] - $r['en_espera'] - $r['en_atencion'])],
            ]),
            'servicios' => $this->dona(array_map(fn (array $s) => ['etiqueta' => $s['nombre'], 'valor' => $s['total']], $m['por_servicio'])),
        ];
    }

    /**
     * @param  list<array{etiqueta: string, valor: int}>  $items
     * @return array{imagen: string, porciones: list<array{etiqueta: string, valor: int, color: string, porcentaje: float}>, total: int}
     */
    private function dona(array $items): array
    {
        $porciones = GraficosPdf::porciones($items);

        return [
            'imagen' => GraficosPdf::dona(array_column($porciones, 'valor'), array_column($porciones, 'color')),
            'porciones' => $porciones,
            'total' => array_sum(array_column($porciones, 'valor')),
        ];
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
