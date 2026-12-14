<?php

namespace App\Modules\Reporting\Exports;

use App\Modules\Reporting\Services\DetalleTurnos;
use App\Modules\Reporting\Services\MetricasTurnos;
use App\Modules\Reporting\Support\FiltroReporte;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Reporte en Excel (F4-R04), como `ReportesController::exportarExcel` de UBA: hojas de
 * resumen, por día, por servicio, por asesor, canal no presencial y turno por turno.
 *
 * Las duraciones van como tiempo de Excel ([h]:mm:ss) y las fechas como fechas, para que
 * se puedan ordenar y sumar. El texto se escribe siempre como texto: una observación que
 * empiece por «=» no se vuelve fórmula.
 */
final class ReporteExcel
{
    private const AZUL = '064B9E';

    private const DURACION = '[h]:mm:ss';

    private const FECHA = 'dd/mm/yyyy hh:mm';

    public function __construct(
        private readonly MetricasTurnos $metricas,
        private readonly DetalleTurnos $detalle,
    ) {}

    /**
     * @param  array<string, string>  $filtrosLegibles
     */
    public function guardar(FiltroReporte $filtro, array $filtrosLegibles, string $destino): void
    {
        $m = $this->metricas->calcular($filtro);
        $libro = new Spreadsheet;
        $libro->getProperties()->setCreator('TURNERO')->setTitle('Reporte de turnos');
        $libro->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

        $this->resumen($libro->getActiveSheet(), $filtro, $filtrosLegibles, $m['resumen'], $m['no_presencial']);
        $this->tabla($libro->createSheet(), 'Por día', ['Día', 'Turnos', 'Atendidos'], array_map(
            fn (array $d) => [Carbon::parse($d['dia']), $d['total'], $d['atendidos']],
            $m['por_dia'],
        ), fechas: [0 => 'dd/mm/yyyy']);
        $this->tabla($libro->createSheet(), 'Por servicio', ['Servicio', 'Turnos', 'Atendidos', 'Espera promedio', 'Atención promedio'], array_map(
            fn (array $s) => [$s['nombre'], $s['total'], $s['atendidos'], $this->tiempo($s['espera_promedio']), $this->tiempo($s['atencion_promedio'])],
            $m['por_servicio'],
        ), duraciones: [3, 4]);
        $this->tabla($libro->createSheet(), 'Por asesor', ['Asesor', 'Atendidos', 'Aplazados', 'Transferidos', 'Atención promedio', 'Tiempo atendiendo'], array_map(
            fn (array $a) => [$a['nombre'], $a['atendidos'], $a['aplazados'], $a['transferidos'], $this->tiempo($a['atencion_promedio']), $this->tiempo($a['atencion_total'])],
            $m['por_asesor'],
        ), duraciones: [4, 5]);
        $this->tabla($libro->createSheet(), 'No presencial', ['Asesor', 'Actividades', 'Tiempo fuera de la ventanilla', 'Correos', 'Llegada a atendido (promedio)'], array_map(
            fn (array $a) => [$a['nombre'], $a['sesiones'], $this->tiempo($a['total_segundos']), $a['correos'], $this->tiempo($a['resolucion_promedio'])],
            $m['no_presencial']['por_asesor'],
        ), duraciones: [2, 4]);
        // Correo por correo: cuándo llegó, cuándo lo tomaron, cuándo quedó atendido y los tres tiempos.
        $this->tabla($libro->createSheet(), 'Correos', ['Asesor', 'Asunto', 'Llegó a la bandeja', 'Lo tomó', 'Atendido', 'Esperó en la bandeja', 'Atención', 'Llegada a atendido'], array_map(
            fn (array $c) => [$c['asesor'], $c['asunto'], $c['recibido'], $c['tomado'], $c['atendido'], $this->tiempo($c['espera']), $this->tiempo($c['atencion']), $this->tiempo($c['resolucion'])],
            $m['no_presencial']['correos_detalle'],
        ), duraciones: [5, 6, 7], fechas: [2 => self::FECHA, 3 => self::FECHA, 4 => self::FECHA]);
        $this->tabla(
            $libro->createSheet(),
            'Turnos',
            ['Código', 'Servicio', 'Transferido desde', 'Asesor', 'Caja', 'Estado', 'Prioritario', 'Sacado', 'Llamado', 'Finalizado', 'Espera', 'Atención', 'Observaciones'],
            $this->detalle->filas($filtro)->map(fn (array $t) => [
                $t['codigo'], $t['servicio'], $t['origen'] ?? '', $t['asesor'], $t['caja'], $t['estado'], $t['prioritario'] ? 'Sí' : 'No',
                $t['sacado'], $t['llamado'], $t['finalizado'], $this->tiempo($t['espera']), $this->tiempo($t['atencion']), $t['observaciones'],
            ]),
            duraciones: [10, 11],
            fechas: [7 => self::FECHA, 8 => self::FECHA, 9 => self::FECHA],
        );

        $libro->setActiveSheetIndex(0);
        (new Xlsx($libro))->save($destino);
        $libro->disconnectWorksheets();
    }

    /**
     * @param  array<string, string>  $filtros
     * @param  array<string, mixed>  $r
     * @param  array<string, mixed>  $np
     */
    private function resumen(Worksheet $hoja, FiltroReporte $filtro, array $filtros, array $r, array $np): void
    {
        $hoja->setTitle('Resumen');
        $hoja->setCellValue('A1', 'Reporte de turnos · '.config('turnero.sede.nombre'));
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB(self::AZUL);
        $filas = [
            ['Periodo', $filtro->desde->format('d/m/Y').' a '.$filtro->hasta->format('d/m/Y')],
            ...array_map(fn ($k, $v) => [$k, $v], array_keys($filtros), $filtros),
            ['Generado', Carbon::now()->format('d/m/Y H:i')],
            null,
            ['Turnos', $r['total']],
            ['Atendidos', $r['atendidos']],
            ['% atendidos', $r['porcentaje_atendidos'] / 100],
            ['Sin atender (en espera o aplazados)', $r['en_espera']],
            ['En atención al generar', $r['en_atencion']],
            ['Cancelados', $r['cancelados']],
            ['Transferidos', $r['transferidos']],
            ['Prioritarios', $r['prioritarios']],
            ['Espera promedio', $this->tiempo($r['espera_promedio'])],
            ['Atención promedio', $this->tiempo($r['atencion_promedio'])],
            ['Tiempo total de atención', $this->tiempo($r['atencion_total'])],
            null,
            ['Actividades no presenciales', $np['sesiones']],
            ['De ellas, por correo', $np['correos']],
            ['Tiempo fuera de la ventanilla', $this->tiempo($np['total_segundos'])],
            ['Correos: espera promedio en la bandeja', $this->tiempo($np['correo']['espera_promedio'])],
            ['Correos: atención promedio', $this->tiempo($np['correo']['atencion_promedio'])],
            ['Correos: llegada a atendido (promedio)', $this->tiempo($np['correo']['resolucion_promedio'])],
            ['Correos: llegada a atendido (el más largo)', $this->tiempo($np['correo']['resolucion_maxima'])],
        ];
        $fila = 3;
        foreach ($filas as $par) {
            if ($par !== null) {
                [$rotulo, $valor] = $par;
                $hoja->setCellValueExplicit("A{$fila}", $rotulo, DataType::TYPE_STRING);
                $this->escribir($hoja, "B{$fila}", $valor);
                $hoja->getStyle("A{$fila}")->getFont()->setBold(true);
                $formato = match (true) {
                    $rotulo === '% atendidos' => '0.0%',
                    str_contains($rotulo, 'promedio') || str_starts_with($rotulo, 'Tiempo') || str_starts_with($rotulo, 'Correos:') => self::DURACION,
                    default => null,
                };
                if ($formato !== null) {
                    $hoja->getStyle("B{$fila}")->getNumberFormat()->setFormatCode($formato);
                }
                $hoja->getStyle("B{$fila}")->getAlignment()->setHorizontal('left');
            }
            $fila++;
        }
        $hoja->getColumnDimension('A')->setWidth(38);
        $hoja->getColumnDimension('B')->setWidth(32);
    }

    /**
     * @param  list<string>  $encabezados
     * @param  iterable<int, list<mixed>>  $filas
     * @param  list<int>  $duraciones  columnas con tiempo
     * @param  array<int, string>  $fechas  columnas con fecha => formato
     */
    private function tabla(Worksheet $hoja, string $titulo, array $encabezados, iterable $filas, array $duraciones = [], array $fechas = []): void
    {
        $hoja->setTitle($titulo);
        foreach ($encabezados as $i => $texto) {
            $hoja->setCellValueExplicit([$i + 1, 1], $texto, DataType::TYPE_STRING);
        }
        $ultima = Coordinate::stringFromColumnIndex(count($encabezados));
        $hoja->getStyle("A1:{$ultima}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::AZUL]],
        ]);

        $fila = 2;
        foreach ($filas as $valores) {
            foreach ($valores as $i => $valor) {
                $this->escribir($hoja, [$i + 1, $fila], $valor);
            }
            $fila++;
        }

        $fin = max(2, $fila - 1);
        foreach ($duraciones as $c) {
            $hoja->getStyle([$c + 1, 2, $c + 1, $fin])->getNumberFormat()->setFormatCode(self::DURACION);
        }
        foreach ($fechas as $c => $formato) {
            $hoja->getStyle([$c + 1, 2, $c + 1, $fin])->getNumberFormat()->setFormatCode($formato);
        }
        $hoja->setAutoFilter("A1:{$ultima}{$fin}");
        $hoja->freezePane('A2');
        foreach (range(1, count($encabezados)) as $c) {
            $hoja->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
    }

    /**
     * @param  string|array{0: int, 1: int}  $celda
     */
    private function escribir(Worksheet $hoja, string|array $celda, mixed $valor): void
    {
        match (true) {
            $valor === null => null,
            $valor instanceof \DateTimeInterface => $hoja->setCellValue($celda, Date::PHPToExcel($valor)),
            is_int($valor), is_float($valor) => $hoja->setCellValue($celda, $valor),
            default => $hoja->setCellValueExplicit($celda, (string) $valor, DataType::TYPE_STRING),
        };
    }

    /**
     * Segundos como fracción de día (el tiempo de Excel); null queda vacío.
     */
    private function tiempo(?int $segundos): ?float
    {
        return $segundos === null ? null : $segundos / 86400;
    }
}
