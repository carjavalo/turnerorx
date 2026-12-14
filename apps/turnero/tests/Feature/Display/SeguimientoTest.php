<?php

namespace Tests\Feature\Display;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * F4-D05: seguimiento del turno en el celular, que se actualiza solo.
 */
class SeguimientoTest extends TestCase
{
    use RefreshDatabase;

    private Turno $turno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $servicio = Servicio::factory()->create(['codigo' => 'F']);
        Turno::factory()->create(['servicio_id' => $servicio->id, 'numero' => 1]);
        $this->turno = Turno::factory()->create(['servicio_id' => $servicio->id, 'numero' => 2]);
    }

    private function urlQr(): string
    {
        return URL::temporarySignedRoute('seguimiento', now()->endOfDay(), ['turno' => $this->turno->id]);
    }

    #[Test]
    public function la_pagina_trae_una_consulta_firmada_que_sigue_el_estado(): void
    {
        $consulta = '';
        $this->get($this->urlQr())->assertOk()->assertInertia(function (Assert $page) use (&$consulta) {
            $page->where('turno.delante', 1);
            $consulta = $page->toArray()['props']['consulta'];
        });

        $this->getJson($consulta)->assertOk()->assertJsonPath('data.estado', 'pendiente')->assertJsonPath('data.delante', 1);

        $caja = Caja::factory()->create(['numero_caja' => 4]);
        $this->turno->update(['estado' => EstadoTurno::Llamado, 'caja_id' => $caja->id, 'fecha_llamado' => now()]);
        $respuesta = $this->getJson($consulta)->assertOk()->assertJsonPath('data.estado', 'llamado')->assertJsonPath('data.caja', 4);
        $this->assertSame([], $respuesta->headers->getCookies());
    }

    #[Test]
    public function la_consulta_vence_con_el_dia_y_no_sirve_para_otro_turno(): void
    {
        $consulta = '';
        $this->get($this->urlQr())->assertInertia(function (Assert $page) use (&$consulta) {
            $consulta = $page->toArray()['props']['consulta'];
        });

        $otro = Turno::query()->whereKeyNot($this->turno->id)->value('id');
        $this->getJson(str_replace("/seguimiento/{$this->turno->id}/", "/seguimiento/{$otro}/", $consulta))->assertForbidden();

        $this->travelTo(Carbon::parse('2026-12-12 07:00'));
        $this->getJson($consulta)->assertForbidden();
    }
}
