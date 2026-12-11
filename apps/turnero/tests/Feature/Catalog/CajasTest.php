<?php

namespace Tests\Feature\Catalog;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Enums\EstadoCaja;
use App\Modules\Catalog\Models\Caja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-C03: CRUD de cajas.
 */
class CajasTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->conSesionUnica(User::factory()->administrador()->create());
    }

    #[Test]
    public function lista_las_cajas_por_numero(): void
    {
        Caja::factory()->create(['numero_caja' => 3]);
        Caja::factory()->create(['numero_caja' => 1]);

        $this->admin()->get('/admin/cajas')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Cajas/Index')
            ->where('cajas.0.numero_caja', 1)
            ->where('cajas.1.numero_caja', 3));
    }

    #[Test]
    public function crea_edita_y_elimina_una_caja(): void
    {
        $this->admin()->post('/admin/cajas', ['numero_caja' => '4', 'nombre' => ' Caja 4 ', 'ubicacion' => '', 'descripcion' => '', 'estado' => 'activa'])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('exito', 'Caja 4 creada.');

        $caja = Caja::query()->where('numero_caja', 4)->firstOrFail();
        $this->assertSame('Caja 4', $caja->nombre);
        $this->assertNull($caja->ubicacion);

        $this->admin()->put("/admin/cajas/{$caja->id}", ['numero_caja' => 4, 'nombre' => 'Caja 4', 'ubicacion' => 'Piso 2', 'estado' => 'inactiva'])
            ->assertSessionHasNoErrors();
        $caja->refresh();
        $this->assertSame(EstadoCaja::Inactiva, $caja->estado);
        $this->assertSame('Piso 2', $caja->ubicacion);

        $this->admin()->delete("/admin/cajas/{$caja->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($caja);
    }

    #[Test]
    public function el_numero_es_unico_y_positivo_pero_el_nombre_se_puede_repetir(): void
    {
        Caja::factory()->create(['numero_caja' => 1, 'nombre' => 'Ventanilla']);

        $this->admin()->post('/admin/cajas', ['numero_caja' => 1, 'nombre' => 'Otra', 'estado' => 'activa'])->assertSessionHasErrors('numero_caja');
        $this->admin()->post('/admin/cajas', ['numero_caja' => 0, 'nombre' => 'Otra', 'estado' => 'activa'])->assertSessionHasErrors('numero_caja');
        $this->admin()->post('/admin/cajas', ['numero_caja' => 2, 'nombre' => 'Ventanilla', 'estado' => 'activa'])->assertSessionHasNoErrors();
    }

    #[Test]
    public function los_errores_de_validacion_estan_en_espanol(): void
    {
        $this->admin()->post('/admin/cajas', ['numero_caja' => '', 'nombre' => '', 'estado' => 'activa'])
            ->assertSessionHasErrors(['nombre' => 'Escriba nombre.', 'numero_caja' => 'Escriba número.']);
    }

    #[Test]
    public function un_asesor_no_administra_cajas(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create())->get('/admin/cajas')->assertForbidden();
    }
}
