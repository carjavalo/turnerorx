<?php

namespace Tests\Unit\Reporting;

use App\Modules\Reporting\Exports\GraficosPdf;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Los gráficos del reporte en PDF: SVG válido, colores fijos y «Otros» con más de seis porciones.
 */
class GraficosPdfTest extends TestCase
{
    private static function svg(string $uri): string
    {
        self::assertStringStartsWith('data:image/svg+xml;base64,', $uri);

        return (string) base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')), true);
    }

    #[Test]
    public function la_dona_agrupa_en_otros_desde_la_septima_porcion_sin_repetir_colores(): void
    {
        $items = array_map(fn (int $i) => ['etiqueta' => "S{$i}", 'valor' => 10 - $i], range(1, 8));
        $items[] = ['etiqueta' => 'Vacío', 'valor' => 0];

        $porciones = GraficosPdf::porciones($items);

        $this->assertCount(6, $porciones);
        $this->assertSame(['S1', 'S2', 'S3', 'S4', 'S5', 'Otros'], array_column($porciones, 'etiqueta'));
        $this->assertSame(4 + 3 + 2, $porciones[5]['valor']);
        $this->assertSame(GraficosPdf::GRIS_OTROS, $porciones[5]['color']);
        $this->assertSame(array_slice(GraficosPdf::PALETA, 0, 5), array_column(array_slice($porciones, 0, 5), 'color'));
        $this->assertEqualsWithDelta(100, array_sum(array_column($porciones, 'porcentaje')), 0.5);
    }

    #[Test]
    public function los_svg_se_leen_y_no_llevan_texto(): void
    {
        $graficos = [
            GraficosPdf::linea([['nombre' => 'A', 'valores' => [1, 5, 2]], ['nombre' => 'B', 'valores' => [0, 3, 2]]]),
            GraficosPdf::linea([['nombre' => 'A', 'valores' => []]]),
            GraficosPdf::barras([0, 4, 2, 0, 0, 1, 0]),
            GraficosPdf::dona([3, 1], ['#1f6fd1', '#f47230']),
            GraficosPdf::dona([5], ['#1f6fd1']),
            GraficosPdf::dona([], []),
        ];

        foreach ($graficos as $uri) {
            $svg = self::svg($uri);
            $this->assertNotFalse(simplexml_load_string($svg), 'SVG bien formado');
            $this->assertStringNotContainsString('<text', $svg);
            $this->assertStringNotContainsString('NAN', strtoupper($svg));
        }
        $this->assertSame(2, substr_count(self::svg(GraficosPdf::dona([5], ['#1f6fd1'])), '<path'), 'Una sola porción es el anillo completo.');
    }

    #[Test]
    public function con_muchos_puntos_se_escribe_un_rotulo_de_cada_tantos(): void
    {
        $this->assertSame(1, GraficosPdf::paso(14));
        $this->assertSame(2, GraficosPdf::paso(31));
        $this->assertSame(23, GraficosPdf::paso(366));
    }
}
