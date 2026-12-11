<?php

namespace Tests\Unit\Queue;

use App\Modules\Queue\Scheduling\CandidatoTurno;
use App\Modules\Queue\Scheduling\PriorityScheduler;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * F4-Q05: regla 5:1 (casos base de F0-03).
 */
class PrioritySchedulerTest extends TestCase
{
    private function n(int $orden, ?int $id = null): CandidatoTurno
    {
        return new CandidatoTurno($id ?? $orden, $orden, false);
    }

    private function p(int $orden, ?int $id = null): CandidatoTurno
    {
        return new CandidatoTurno($id ?? $orden, $orden, true);
    }

    /**
     * Simula llamados sucesivos y devuelve los órdenes en que salieron.
     *
     * @param  list<CandidatoTurno>  $pendientes
     * @return list<string>
     */
    private function simular(array $pendientes, int $normalesPrevios = 0): array
    {
        $scheduler = new PriorityScheduler;
        $salida = [];
        $normales = $normalesPrevios;

        while (($elegido = $scheduler->elegir($pendientes, $normales)) !== null) {
            $salida[] = ($elegido->prioritario ? 'P' : 'N').$elegido->orden;
            $normales = $elegido->prioritario ? 0 : $normales + 1;
            $pendientes = array_values(array_filter($pendientes, fn (CandidatoTurno $c) => $c !== $elegido));
        }

        return $salida;
    }

    #[Test]
    public function sin_pendientes_no_elige_nada(): void
    {
        $this->assertNull((new PriorityScheduler)->elegir([], 0));
    }

    #[Test]
    public function con_un_solo_tipo_sale_el_de_menor_orden(): void
    {
        $this->assertSame(['N1', 'N2', 'N3'], $this->simular([$this->n(3), $this->n(1), $this->n(2)]));
        $this->assertSame(['P4', 'P9'], $this->simular([$this->p(9), $this->p(4)]));
    }

    #[Test]
    public function orden_natural_el_prioritario_no_espera_si_va_antes(): void
    {
        // F0-03 caso 2: N-001, P-002, N-003.
        $this->assertSame(['N1', 'P2', 'N3'], $this->simular([$this->n(1), $this->p(2), $this->n(3)]));
    }

    #[Test]
    public function el_prioritario_se_adelanta_tras_cinco_normales(): void
    {
        // F0-03 caso 3: N-001..N-006 y P-007, sin normales previos.
        $pendientes = [...array_map(fn (int $i) => $this->n($i), range(1, 6)), $this->p(7)];

        $this->assertSame(['N1', 'N2', 'N3', 'N4', 'N5', 'P7', 'N6'], $this->simular($pendientes));
    }

    #[Test]
    public function cuenta_los_normales_llamados_antes(): void
    {
        // Ya se llamaron 4 normales desde el último prioritario: basta uno más.
        $this->assertSame(['N1', 'P9', 'N2'], $this->simular([$this->n(1), $this->n(2), $this->p(9)], 4));
        $this->assertSame('P', (new PriorityScheduler)->elegir([$this->n(1), $this->p(9)], 7)?->prioritario ? 'P' : 'N');
    }

    #[Test]
    public function ante_el_mismo_orden_sale_el_emitido_antes(): void
    {
        // Dos servicios con su propio 1: decide el id.
        $elegido = (new PriorityScheduler)->elegir([$this->n(1, 20), $this->n(1, 10)], 0);

        $this->assertSame(10, $elegido?->id);
    }
}
