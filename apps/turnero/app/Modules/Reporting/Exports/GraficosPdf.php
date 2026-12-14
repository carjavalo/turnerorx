<?php

namespace App\Modules\Reporting\Exports;

/**
 * Los gráficos del reporte en PDF (los mismos de la página de reportes): líneas, donas y
 * barras dibujadas en SVG y puestas como imagen. El SVG no lleva texto (Dompdf no lo
 * dibuja bien); los rótulos, las cifras y las leyendas van en HTML alrededor.
 *
 * La paleta y su orden son los de `resources/js/components/graficos/paleta.ts`, validada
 * con la skill dataviz. Como naranja, amarillo y rosa tienen poco contraste sobre blanco,
 * cada gráfico va con sus cifras escritas al lado.
 */
final class GraficosPdf
{
    public const PALETA = ['#1f6fd1', '#f47230', '#00a383', '#f2a600', '#6a4ce2', '#ee7fac'];

    public const GRIS_OTROS = '#98a6b8';

    /** Porciones de una dona antes de agrupar el resto en «Otros». */
    public const MAX_PORCIONES = 6;

    private const GUIA = '#e6ebf1';

    public static function color(int $indice): string
    {
        return self::PALETA[$indice % count(self::PALETA)];
    }

    /**
     * Líneas sobre los mismos puntos (por día o por hora). El punto i queda en el centro de
     * la columna i de `n`, así una tabla de rótulos con `n` celdas iguales queda alineada.
     *
     * @param  list<array{nombre: string, valores: list<int>}>  $series
     */
    public static function linea(array $series, int $ancho = 1000, int $alto = 165): string
    {
        $n = max(1, count($series[0]['valores'] ?? []));
        $maximo = max(1, ...array_map(fn (array $s) => max([0, ...$s['valores']]), $series));
        $margen = 8;
        $util = $alto - 2 * $margen;
        $x = fn (int $i): float => round(($i + 0.5) / $n * $ancho, 2);
        $y = fn (int $v): float => round($margen + $util - $v / $maximo * $util, 2);

        $svg = '';
        foreach ([0, 0.5, 1] as $f) {
            $yy = round($margen + $util - $f * $util, 2);
            $svg .= "<line x1=\"0\" y1=\"{$yy}\" x2=\"{$ancho}\" y2=\"{$yy}\" stroke=\"".self::GUIA.'" stroke-width="'.($f === 0 ? 2 : 1).'"/>';
        }

        foreach ($series as $i => $s) {
            $color = self::color($i);
            $puntos = array_map(fn (int $v, int $k) => $x($k).','.$y($v), $s['valores'], array_keys($s['valores']));
            if ($i === 0 && count($puntos) > 1) {
                // Área suave bajo la primera serie (color claro sólido: Dompdf no maneja bien la opacidad).
                $base = $y(0);
                $svg .= '<polygon points="'.$x(0).",{$base} ".implode(' ', $puntos).' '.$x(count($puntos) - 1).",{$base}\" fill=\"#e4eefb\"/>";
            }
            if (count($puntos) > 1) {
                $svg .= '<polyline points="'.implode(' ', $puntos)."\" fill=\"none\" stroke=\"{$color}\" stroke-width=\"3\" stroke-linejoin=\"round\" stroke-linecap=\"round\"/>";
            }
            if ($n <= 31) {
                foreach ($s['valores'] as $k => $v) {
                    $svg .= '<circle cx="'.$x($k).'" cy="'.$y($v)."\" r=\"4.5\" fill=\"{$color}\" stroke=\"#ffffff\" stroke-width=\"2\"/>";
                }
            }
        }

        return self::imagen($svg, $ancho, $alto);
    }

    /**
     * Barras verticales (una por columna, alineadas como en `linea`).
     *
     * @param  list<int>  $valores
     */
    public static function barras(array $valores, int $ancho = 1000, int $alto = 160): string
    {
        $n = max(1, count($valores));
        $maximo = max(1, ...$valores);
        $columna = $ancho / $n;
        $grueso = min(70, $columna * 0.6);
        $svg = "<line x1=\"0\" y1=\"{$alto}\" x2=\"{$ancho}\" y2=\"{$alto}\" stroke=\"".self::GUIA.'" stroke-width="2"/>';
        foreach ($valores as $i => $v) {
            if ($v <= 0) {
                continue;
            }
            $h = max(4, round($v / $maximo * ($alto - 4), 2));
            $xx = round($i * $columna + ($columna - $grueso) / 2, 2);
            $svg .= "<rect x=\"{$xx}\" y=\"".round($alto - $h, 2).'" width="'.round($grueso, 2)."\" height=\"{$h}\" rx=\"4\" fill=\"".self::PALETA[0].'"/>';
        }

        return self::imagen($svg, $ancho, $alto);
    }

    /**
     * Dona: un anillo con una porción por valor, separadas por una línea blanca.
     *
     * @param  list<int>  $valores  ya agrupados (ver `porciones`)
     * @param  list<string>  $colores
     */
    public static function dona(array $valores, array $colores, int $lado = 200): string
    {
        $total = array_sum($valores);
        $c = $lado / 2;
        $externo = $c - 4;
        $interno = $externo * 0.6;
        if ($total <= 0) {
            return self::imagen(self::anillo($c, $externo, $interno, self::GUIA), $lado, $lado);
        }

        $svg = '';
        $angulo = -M_PI / 2;
        foreach ($valores as $i => $v) {
            if ($v <= 0) {
                continue;
            }
            $color = $colores[$i] ?? self::GRIS_OTROS;
            if ($v === $total) {
                $svg .= self::anillo($c, $externo, $interno, $color);
                break;
            }
            $barrido = $v / $total * 2 * M_PI;
            $svg .= self::porcion($c, $externo, $interno, $angulo, $angulo + $barrido, $color);
            $angulo += $barrido;
        }

        return self::imagen($svg, $lado, $lado);
    }

    /**
     * Las porciones de una dona con su color: las primeras cinco por valor y el resto en
     * «Otros» cuando hay más de seis (ningún color se repite ni se inventa).
     *
     * @param  list<array{etiqueta: string, valor: int}>  $items
     * @return list<array{etiqueta: string, valor: int, color: string, porcentaje: float}>
     */
    public static function porciones(array $items): array
    {
        $items = array_values(array_filter($items, fn (array $i) => $i['valor'] > 0));
        if (count($items) > self::MAX_PORCIONES) {
            usort($items, fn (array $a, array $b) => $b['valor'] <=> $a['valor']);
            $resto = array_slice($items, self::MAX_PORCIONES - 1);
            $items = [...array_slice($items, 0, self::MAX_PORCIONES - 1), ['etiqueta' => 'Otros', 'valor' => array_sum(array_column($resto, 'valor')), 'otros' => true]];
        }
        $total = max(1, array_sum(array_column($items, 'valor')));

        return array_map(fn (array $i, int $k) => [
            'etiqueta' => $i['etiqueta'],
            'valor' => $i['valor'],
            'color' => isset($i['otros']) ? self::GRIS_OTROS : self::color($k),
            'porcentaje' => round($i['valor'] / $total * 100, 1),
        ], $items, array_keys($items));
    }

    /**
     * Cuántos rótulos del eje se escriben: con muchos puntos, uno de cada `paso`.
     */
    public static function paso(int $puntos, int $maximo = 16): int
    {
        return max(1, (int) ceil($puntos / $maximo));
    }

    private static function porcion(float $c, float $re, float $ri, float $desde, float $hasta, string $color, string $borde = '#ffffff'): string
    {
        $grande = $hasta - $desde > M_PI ? 1 : 0;
        $p = fn (float $r, float $a): string => round($c + $r * cos($a), 3).' '.round($c + $r * sin($a), 3);

        return '<path d="M '.$p($re, $desde)." A {$re} {$re} 0 {$grande} 1 ".$p($re, $hasta).' L '.$p($ri, $hasta)." A {$ri} {$ri} 0 {$grande} 0 ".$p($ri, $desde)." Z\" fill=\"{$color}\" stroke=\"{$borde}\" stroke-width=\"2\"/>";
    }

    private static function anillo(float $c, float $re, float $ri, string $color): string
    {
        // Dos medias porciones: un arco de 360° no se puede dibujar con una sola orden A.
        // El borde es del mismo color para que no se vea la unión.
        return self::porcion($c, $re, $ri, -M_PI / 2, M_PI / 2, $color, $color).self::porcion($c, $re, $ri, M_PI / 2, 3 * M_PI / 2, $color, $color);
    }

    private static function imagen(string $contenido, int $ancho, int $alto): string
    {
        $svg = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$ancho}\" height=\"{$alto}\" viewBox=\"0 0 {$ancho} {$alto}\">{$contenido}</svg>";

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
