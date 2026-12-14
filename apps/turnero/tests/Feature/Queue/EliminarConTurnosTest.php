<?php

namespace Tests\Feature\Queue;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-Q01: lo que tiene turnos (vivos o en el historial) no se elimina.
 */
class EliminarConTurnosTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->conSesionUnica(User::factory()->administrador()->create());
    }

    #[Test]
    public function no_se_elimina_un_servicio_con_turnos(): void
    {
        $servicio = Servicio::factory()->create();
        Turno::factory()->create(['servicio_id' => $servicio->id]);

        $this->admin()->delete("/admin/servicios/{$servicio->id}")->assertSessionHasErrors('servicio_con_turnos');
        $this->assertModelExists($servicio);
    }

    #[Test]
    public function tampoco_si_solo_es_el_origen_de_un_turno_transferido(): void
    {
        $origen = Servicio::factory()->create();
        $destino = Servicio::factory()->create();
        Turno::factory()->create(['servicio_id' => $destino->id, 'servicio_origen_id' => $origen->id]);

        $this->admin()->delete("/admin/servicios/{$origen->id}")->assertSessionHasErrors('servicio_con_turnos');
    }

    #[Test]
    public function no_se_elimina_una_caja_con_turnos(): void
    {
        $caja = Caja::factory()->create();
        Turno::factory()->llamado($caja->id)->create();

        $this->admin()->delete("/admin/cajas/{$caja->id}")->assertSessionHasErrors('caja_con_turnos');
        $this->assertModelExists($caja);
    }

    #[Test]
    public function no_se_elimina_un_asesor_que_atendio_turnos_aunque_se_hayan_borrado(): void
    {
        $asesor = User::factory()->asesor()->create();
        // Reinicio de emergencia: el turno se borra, el historial queda.
        Turno::factory()->atendido(null, $asesor->id)->create()->delete();

        $this->admin()->delete("/admin/usuarios/{$asesor->id}")->assertSessionHasErrors('usuario_con_turnos');
        $this->assertModelExists($asesor);
    }

    #[Test]
    public function sin_turnos_se_eliminan_como_antes(): void
    {
        $servicio = Servicio::factory()->create();
        $caja = Caja::factory()->create();
        $asesor = User::factory()->asesor()->create();

        $this->admin()->delete("/admin/servicios/{$servicio->id}")->assertSessionHasNoErrors();
        $this->admin()->delete("/admin/cajas/{$caja->id}")->assertSessionHasNoErrors();
        $this->admin()->delete("/admin/usuarios/{$asesor->id}")->assertSessionHasNoErrors();

        $this->assertModelMissing($servicio);
        $this->assertModelMissing($caja);
        $this->assertModelMissing($asesor);
    }
}
