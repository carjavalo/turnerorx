<?php

namespace Tests\Feature\Display;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\TipoLlamado;
use App\Modules\Queue\Models\LlamadoTurno;
use App\Modules\Queue\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * F4-D01 y F4-D02: estado público de la TV y su página.
 */
class TvTest extends TestCase
{
    use RefreshDatabase;

    private Caja $caja;

    private Servicio $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $this->caja = Caja::factory()->create(['numero_caja' => 2]);
        $this->servicio = Servicio::factory()->create(['codigo' => 'AC']);
    }

    private function llamado(int $numero, ?Servicio $servicio = null, int $segundos = 0): LlamadoTurno
    {
        $turno = Turno::factory()->llamado($this->caja->id)->create([
            'servicio_id' => ($servicio ?? $this->servicio)->id,
            'numero' => $numero,
            'fecha_llamado' => now()->addSeconds($segundos),
        ]);

        return LlamadoTurno::registrar($turno, $this->caja, TipoLlamado::Llamado);
    }

    #[Test]
    public function sin_desde_entrega_los_ultimos_llamados_y_ningun_anuncio(): void
    {
        foreach (range(1, 6) as $n) {
            $this->llamado($n, segundos: $n);
        }

        $this->getJson('/tv/estado')
            ->assertOk()
            ->assertJsonCount(5, 'data.llamados')
            ->assertJsonPath('data.llamados.0.codigo', 'AC-006')
            ->assertJsonPath('data.llamados.0.caja', 2)
            ->assertJsonPath('data.anuncios', [])
            ->assertJsonPath('data.ultimo_id', LlamadoTurno::query()->max('id'));
    }

    #[Test]
    public function entrega_los_anuncios_nuevos_en_orden_con_su_voz(): void
    {
        $primero = $this->llamado(1);
        $this->llamado(2);
        $this->llamado(3);

        $respuesta = $this->getJson("/tv/estado?desde={$primero->id}")->assertOk();

        $this->assertSame(['AC-002', 'AC-003'], array_column($respuesta->json('data.anuncios'), 'codigo'));
        $this->assertSame('/audio/voz/frases/turno.mp3', $respuesta->json('data.anuncios.0.audio.0'));
        $this->assertContains('/audio/voz/numeros/2.mp3', $respuesta->json('data.anuncios.0.audio'));
    }

    #[Test]
    public function no_muestra_los_servicios_que_ocultan_sus_turnos(): void
    {
        $oculto = Servicio::factory()->create(['codigo' => 'OC', 'ocultar_turno' => true]);
        $this->llamado(1, $oculto);

        $this->getJson('/tv/estado?desde=0')->assertJsonPath('data.llamados', [])->assertJsonPath('data.anuncios', []);
    }

    #[Test]
    public function el_polling_no_abre_sesion_ni_deja_cookies(): void
    {
        $respuesta = $this->getJson('/tv/estado?desde=0')->assertOk();

        $this->assertSame([], $respuesta->headers->getCookies());
    }

    #[Test]
    public function la_pagina_es_publica_y_llega_con_el_estado(): void
    {
        $this->llamado(1);

        $this->get('/tv')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Tv/Pantalla')
            ->where('estado.llamados.0.codigo', 'AC-001')
            ->has('sede'));
    }
}
