<?php

namespace Tests\Feature\Catalog;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Actions\OcuparCaja;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Catalog\Services\OcupacionCajas;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-C04: selección, ocupación y liberación de caja (casos base de F0-04).
 */
class OcupacionCajasTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    /**
     * Deja al asesor con una sesión viva ocupando la caja, como si la hubiera elegido.
     */
    private function ocupadaPor(User $asesor, Caja $caja): void
    {
        $sesion = Str::random(40);
        $asesor->forceFill(['session_id' => $sesion, 'session_start' => now(), 'last_activity' => now()])->save();
        $caja->forceFill(['asesor_activo_id' => $asesor->id, 'session_id' => $sesion, 'fecha_asignacion' => now()])->save();
    }

    #[Test]
    public function el_asesor_sin_caja_ve_las_cajas_activas_y_cual_esta_en_uso(): void
    {
        $ana = User::factory()->asesor()->create(['nombre_completo' => 'Ana Gómez']);
        $uno = Caja::factory()->create(['numero_caja' => 1]);
        Caja::factory()->create(['numero_caja' => 2]);
        Caja::factory()->create(['numero_caja' => 3, 'estado' => 'inactiva']);
        $this->ocupadaPor($ana, $uno);

        $this->conSesionUnica(User::factory()->asesor()->create())->get('/asesor')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Asesor/Inicio')
            ->where('caja', null)
            ->has('cajas', 2)
            ->where('cajas.0.ocupada_por', 'Ana Gómez')
            ->where('cajas.1.ocupada_por', null)
            ->missing('cajas.0.session_id'));
    }

    #[Test]
    public function el_asesor_toma_una_caja_y_la_ve_como_suya(): void
    {
        $asesor = User::factory()->asesor()->create();
        $caja = Caja::factory()->create(['numero_caja' => 3]);

        $this->conSesionUnica($asesor)->post('/asesor/caja', ['caja_id' => $caja->id])
            ->assertRedirect('/asesor')
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('exito', 'Está atendiendo en la caja 3.');

        $caja->refresh();
        $this->assertSame($asesor->id, $caja->asesor_activo_id);
        $this->assertSame($asesor->fresh()?->session_id, $caja->session_id);
        $this->assertNotNull($caja->fecha_asignacion);

        $this->conCookieDeSesion((string) $caja->session_id)->actingAs($asesor)->get('/asesor')
            ->assertInertia(fn (Assert $page) => $page->where('caja.numero_caja', 3));
    }

    #[Test]
    public function otro_asesor_no_puede_tomar_una_caja_en_uso(): void
    {
        $ana = User::factory()->asesor()->create(['nombre_completo' => 'Ana Gómez']);
        $caja = Caja::factory()->create(['numero_caja' => 1]);
        $this->ocupadaPor($ana, $caja);

        $this->conSesionUnica(User::factory()->asesor()->create())->from('/asesor')
            ->post('/asesor/caja', ['caja_id' => $caja->id])
            ->assertRedirect('/asesor')
            ->assertSessionHasErrors(['caja_ocupada' => 'La caja 1 la está usando Ana Gómez. Elija otra.']);

        $this->assertSame($ana->id, $caja->fresh()?->asesor_activo_id);
    }

    #[Test]
    public function una_caja_inactiva_no_se_puede_tomar(): void
    {
        $caja = Caja::factory()->create(['estado' => 'inactiva']);

        $this->conSesionUnica(User::factory()->asesor()->create())
            ->post('/asesor/caja', ['caja_id' => $caja->id])
            ->assertSessionHasErrors('caja_inactiva');
    }

    #[Test]
    public function al_tomar_otra_caja_suelta_la_anterior(): void
    {
        $asesor = User::factory()->asesor()->create();
        $uno = Caja::factory()->create();
        $dos = Caja::factory()->create();

        $this->conSesionUnica($asesor)->post('/asesor/caja', ['caja_id' => $uno->id]);
        $this->conCookieDeSesion((string) $asesor->fresh()?->session_id)->actingAs($asesor)->post('/asesor/caja', ['caja_id' => $dos->id]);

        $this->assertNull($uno->fresh()?->asesor_activo_id);
        $this->assertSame($asesor->id, $dos->fresh()?->asesor_activo_id);
    }

    #[Test]
    public function al_salir_se_libera_su_caja(): void
    {
        $asesor = User::factory()->asesor()->create();
        $caja = Caja::factory()->create();

        $this->conSesionUnica($asesor)->post('/asesor/caja', ['caja_id' => $caja->id]);
        $this->conCookieDeSesion((string) $asesor->fresh()?->session_id)->actingAs($asesor)->post('/logout');

        $this->assertNull($caja->fresh()?->asesor_activo_id);
    }

    #[Test]
    public function el_asesor_puede_soltar_su_caja(): void
    {
        $asesor = User::factory()->asesor()->create();
        $caja = Caja::factory()->create();

        $this->conSesionUnica($asesor)->post('/asesor/caja', ['caja_id' => $caja->id]);
        $this->conCookieDeSesion((string) $asesor->fresh()?->session_id)->actingAs($asesor)->delete('/asesor/caja')
            ->assertRedirect('/asesor')
            ->assertInertiaFlash('exito', 'Caja liberada.');

        $this->assertNull($caja->fresh()?->asesor_activo_id);
    }

    #[Test]
    public function tras_15_minutos_sin_actividad_la_caja_queda_libre_para_otro(): void
    {
        $ana = User::factory()->asesor()->create();
        $caja = Caja::factory()->create();
        $this->ocupadaPor($ana, $caja);

        $this->travel(16)->minutes();

        $otro = User::factory()->asesor()->create();
        $this->conSesionUnica($otro)->post('/asesor/caja', ['caja_id' => $caja->id])->assertSessionHasNoErrors();
        $this->assertSame($otro->id, $caja->fresh()?->asesor_activo_id);
    }

    #[Test]
    public function si_la_cuenta_se_abre_en_otro_equipo_la_caja_vieja_deja_de_contar(): void
    {
        $ana = User::factory()->asesor()->create();
        $caja = Caja::factory()->create();
        $this->ocupadaPor($ana, $caja);

        // Ana entra desde otro equipo: su session_id cambia.
        $ana->forceFill(['session_id' => Str::random(40), 'last_activity' => now()])->save();

        $caja->load('asesorActivo');
        $this->assertNull(app(OcupacionCajas::class)->ocupante($caja));
    }

    #[Test]
    public function dos_asesores_no_quedan_con_la_misma_caja(): void
    {
        $caja = Caja::factory()->create();
        $ana = User::factory()->asesor()->create();
        $luis = User::factory()->asesor()->create();
        $ana->forceFill(['session_id' => 'sesion-ana', 'last_activity' => now()])->save();
        $luis->forceFill(['session_id' => 'sesion-luis', 'last_activity' => now()])->save();

        $ocupar = app(OcuparCaja::class);
        $ocupar($ana, $caja, 'sesion-ana', null);

        $this->expectException(BusinessRuleException::class);
        $ocupar($luis, $caja, 'sesion-luis', null);
    }

    #[Test]
    public function el_administrador_ve_quien_usa_cada_caja_y_puede_liberarla(): void
    {
        $ana = User::factory()->asesor()->create(['nombre_completo' => 'Ana Gómez']);
        $caja = Caja::factory()->create(['numero_caja' => 2]);
        $this->ocupadaPor($ana, $caja);
        $admin = User::factory()->administrador()->create();

        $this->conSesionUnica($admin)->get('/admin/cajas')->assertInertia(fn (Assert $page) => $page
            ->where('cajas.0.ocupada_por', 'Ana Gómez')
            ->whereType('cajas.0.ocupada_desde', 'string'));

        $this->conSesionUnica($admin)->post("/admin/cajas/{$caja->id}/liberar")
            ->assertInertiaFlash('exito', 'Caja 2 liberada.');
        $this->assertNull($caja->fresh()?->asesor_activo_id);
    }

    #[Test]
    public function no_se_elimina_ni_desactiva_una_caja_en_uso(): void
    {
        $ana = User::factory()->asesor()->create();
        $caja = Caja::factory()->create(['numero_caja' => 5]);
        $this->ocupadaPor($ana, $caja);
        $admin = User::factory()->administrador()->create();

        $this->conSesionUnica($admin)->delete("/admin/cajas/{$caja->id}")->assertSessionHasErrors('caja_ocupada');
        $this->conSesionUnica($admin)->put("/admin/cajas/{$caja->id}", ['numero_caja' => 5, 'nombre' => 'Caja 5', 'estado' => 'inactiva'])
            ->assertSessionHasErrors('caja_ocupada');

        $this->assertModelExists($caja);
        $this->assertSame('activa', $caja->fresh()?->estado->value);
    }

    #[Test]
    public function el_asesor_ve_sus_servicios_asignados_activos(): void
    {
        $asesor = User::factory()->asesor()->create();
        $padre = Servicio::factory()->create(['nombre' => 'Citas']);
        $sub = Servicio::factory()->subservicioDe($padre)->create(['nombre' => 'Asignación', 'codigo' => 'AC']);
        $inactivo = Servicio::factory()->inactivo()->create();
        $asesor->belongsToMany(Servicio::class, 'user_servicio')->attach([$sub->id, $inactivo->id]);

        $this->conSesionUnica($asesor)->get('/asesor')->assertInertia(fn (Assert $page) => $page
            ->has('servicios', 1)
            ->where('servicios.0.codigo', 'AC')
            ->where('servicios.0.grupo', 'Citas'));
    }

    #[Test]
    public function un_administrador_no_usa_la_estacion(): void
    {
        $this->conSesionUnica(User::factory()->administrador()->create())->post('/asesor/caja', ['caja_id' => 1])->assertForbidden();
    }
}
