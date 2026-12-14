<?php

namespace Tests\Feature\Catalog;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-C01: CRUD de servicios y subservicios (dos niveles).
 */
class ServiciosTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->conSesionUnica(User::factory()->administrador()->create());
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return [
            'nombre' => 'Consulta prioritaria',
            'codigo' => 'cp',
            'descripcion' => '',
            'nivel' => 'servicio',
            'servicio_padre_id' => null,
            'estado' => 'activo',
            'orden' => '',
            'ocultar_turno' => false,
            'requiere_priorizacion' => true,
            ...$cambios,
        ];
    }

    #[Test]
    public function lista_servicios_principales_con_sus_subservicios_en_orden(): void
    {
        $lab = Servicio::factory()->create(['nombre' => 'Laboratorio', 'orden' => 2]);
        $citas = Servicio::factory()->create(['nombre' => 'Citas', 'orden' => 1]);
        Servicio::factory()->subservicioDe($lab)->create(['nombre' => 'Toma de muestras', 'orden' => 1]);

        $this->admin()->get('/admin/servicios')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Servicios/Index')
            ->has('servicios', 2)
            ->where('servicios.0.id', $citas->id)
            ->where('servicios.1.nombre', 'Laboratorio')
            ->where('servicios.1.subservicios.0.nombre', 'Toma de muestras'));
    }

    #[Test]
    public function crea_un_servicio_con_codigo_en_mayusculas_y_orden_al_final(): void
    {
        Servicio::factory()->create(['orden' => 4]);

        $this->admin()->post('/admin/servicios', $this->datos())
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('exito', 'Servicio «Consulta prioritaria» creado.');

        $servicio = Servicio::query()->where('nombre', 'Consulta prioritaria')->firstOrFail();
        $this->assertSame('CP', $servicio->codigo);
        $this->assertSame(5, $servicio->orden);
        $this->assertNull($servicio->descripcion);
        $this->assertTrue($servicio->requiere_priorizacion);
    }

    #[Test]
    public function el_codigo_es_unico_y_solo_admite_letras_numeros_y_guion(): void
    {
        Servicio::factory()->create(['codigo' => 'CP']);

        $this->admin()->post('/admin/servicios', $this->datos(['codigo' => 'cp']))->assertSessionHasErrors('codigo');
        $this->admin()->post('/admin/servicios', $this->datos(['codigo' => 'C P']))->assertSessionHasErrors('codigo');
        $this->admin()->post('/admin/servicios', $this->datos(['codigo' => 'LAB-2', 'nombre' => 'Lab 2']))->assertSessionHasNoErrors();
    }

    #[Test]
    public function un_subservicio_apaga_la_pregunta_de_prioridad_de_su_padre(): void
    {
        $padre = Servicio::factory()->create(['requiere_priorizacion' => true]);

        $this->admin()->post('/admin/servicios', $this->datos([
            'nombre' => 'Toma de muestras', 'codigo' => 'TM', 'nivel' => 'subservicio', 'servicio_padre_id' => $padre->id,
        ]))->assertSessionHasNoErrors();

        $this->assertFalse($padre->fresh()?->requiere_priorizacion);
        $this->assertSame($padre->id, Servicio::query()->where('codigo', 'TM')->value('servicio_padre_id'));
    }

    #[Test]
    public function solo_hay_dos_niveles(): void
    {
        $padre = Servicio::factory()->create();
        $sub = Servicio::factory()->subservicioDe($padre)->create();

        // Un subservicio no puede ser padre.
        $this->admin()->post('/admin/servicios', $this->datos(['nivel' => 'subservicio', 'servicio_padre_id' => $sub->id]))
            ->assertSessionHasErrors('servicio_padre_id');

        // Un servicio con subservicios no puede volverse subservicio.
        $otro = Servicio::factory()->create();
        $this->admin()->put("/admin/servicios/{$padre->id}", $this->datos([
            'nombre' => $padre->nombre, 'codigo' => $padre->codigo, 'nivel' => 'subservicio', 'servicio_padre_id' => $otro->id,
        ]))->assertSessionHasErrors('nivel');

        // Ni de sí mismo.
        $this->admin()->put("/admin/servicios/{$otro->id}", $this->datos([
            'nombre' => $otro->nombre, 'codigo' => $otro->codigo, 'nivel' => 'subservicio', 'servicio_padre_id' => $otro->id,
        ]))->assertSessionHasErrors('servicio_padre_id');

        $this->assertNull($padre->fresh()?->servicio_padre_id);
    }

    #[Test]
    public function un_servicio_con_subservicios_activos_no_pregunta_prioridad(): void
    {
        $padre = Servicio::factory()->create();
        Servicio::factory()->subservicioDe($padre)->create();

        $this->admin()->put("/admin/servicios/{$padre->id}", $this->datos([
            'nombre' => $padre->nombre, 'codigo' => $padre->codigo, 'requiere_priorizacion' => true,
        ]))->assertSessionHasNoErrors();

        $this->assertFalse($padre->fresh()?->requiere_priorizacion);
    }

    #[Test]
    public function editar_sin_cambiar_de_grupo_conserva_el_orden(): void
    {
        $servicio = Servicio::factory()->create(['orden' => 7]);
        Servicio::factory()->create(['orden' => 9]);

        $this->admin()->put("/admin/servicios/{$servicio->id}", $this->datos(['nombre' => 'Nuevo nombre', 'codigo' => $servicio->codigo]))
            ->assertSessionHasNoErrors();

        $servicio->refresh();
        $this->assertSame(7, $servicio->orden);
        $this->assertSame('Nuevo nombre', $servicio->nombre);
    }

    #[Test]
    public function no_elimina_un_servicio_con_subservicios(): void
    {
        $padre = Servicio::factory()->create();
        $sub = Servicio::factory()->subservicioDe($padre)->create();

        $this->admin()->from('/admin/servicios')->delete("/admin/servicios/{$padre->id}")
            ->assertRedirect('/admin/servicios')
            ->assertSessionHasErrors('servicio_con_subservicios');
        $this->assertModelExists($padre);

        $this->admin()->delete("/admin/servicios/{$sub->id}")->assertSessionHasNoErrors();
        $this->admin()->delete("/admin/servicios/{$padre->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($padre);
    }

    #[Test]
    public function un_asesor_no_administra_servicios(): void
    {
        $asesor = User::factory()->asesor()->create();

        $this->conSesionUnica($asesor)->get('/admin/servicios')->assertForbidden();
        $this->conSesionUnica($asesor)->post('/admin/servicios', $this->datos())->assertForbidden();
        $this->assertDatabaseCount('servicios', 0);
    }
}
