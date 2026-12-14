<?php

namespace Tests\Feature\Catalog;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-C05: asignación de servicios a asesores.
 */
class AsignacionServiciosTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->conSesionUnica(User::factory()->administrador()->create());
    }

    /**
     * @return list<int>
     */
    private function asignados(User $asesor): array
    {
        return DB::table('user_servicio')->where('user_id', $asesor->id)->orderBy('servicio_id')->pluck('servicio_id')->map(fn ($id) => (int) $id)->all();
    }

    #[Test]
    public function reemplaza_la_lista_de_servicios_del_asesor(): void
    {
        $asesor = User::factory()->asesor()->create(['nombre_completo' => 'Ana']);
        [$a, $b, $c] = Servicio::factory()->count(3)->create()->all();

        $this->admin()->put("/admin/usuarios/{$asesor->id}/servicios", ['servicios' => [$a->id, $b->id]])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('exito', 'Ana atiende 2 servicios.');
        $this->assertSame([$a->id, $b->id], $this->asignados($asesor));

        $this->admin()->put("/admin/usuarios/{$asesor->id}/servicios", ['servicios' => [$c->id]]);
        $this->assertSame([$c->id], $this->asignados($asesor));

        $this->admin()->put("/admin/usuarios/{$asesor->id}/servicios", ['servicios' => []])
            ->assertInertiaFlash('exito', 'Ana quedó sin servicios asignados.');
        $this->assertSame([], $this->asignados($asesor));
    }

    #[Test]
    public function elegir_un_servicio_que_agrupa_asigna_sus_subservicios_activos(): void
    {
        $asesor = User::factory()->asesor()->create();
        $padre = Servicio::factory()->create();
        $uno = Servicio::factory()->subservicioDe($padre)->create();
        $dos = Servicio::factory()->subservicioDe($padre)->create();
        Servicio::factory()->subservicioDe($padre)->inactivo()->create();

        $this->admin()->put("/admin/usuarios/{$asesor->id}/servicios", ['servicios' => [$padre->id]])->assertSessionHasNoErrors();

        $this->assertSame([$uno->id, $dos->id], $this->asignados($asesor));
    }

    #[Test]
    public function solo_servicios_activos_y_solo_a_asesores(): void
    {
        $asesor = User::factory()->asesor()->create();
        $inactivo = Servicio::factory()->inactivo()->create();
        $activo = Servicio::factory()->create();

        $this->admin()->put("/admin/usuarios/{$asesor->id}/servicios", ['servicios' => [$inactivo->id]])->assertSessionHasErrors('servicios');
        $this->admin()->put("/admin/usuarios/{$asesor->id}/servicios", ['servicios' => [999]])->assertSessionHasErrors('servicios.0');

        $otroAdmin = User::factory()->administrador()->create();
        $this->admin()->put("/admin/usuarios/{$otroAdmin->id}/servicios", ['servicios' => [$activo->id]])->assertSessionHasErrors('solo_asesores');

        $this->assertSame([], $this->asignados($asesor));
    }

    #[Test]
    public function la_pagina_de_usuarios_trae_las_asignaciones_y_el_catalogo_activo(): void
    {
        $asesor = User::factory()->asesor()->create(['nombre_completo' => 'Zoe']);
        $padre = Servicio::factory()->create(['nombre' => 'Citas']);
        $sub = Servicio::factory()->subservicioDe($padre)->create();
        Servicio::factory()->inactivo()->create();
        $asesor->belongsToMany(Servicio::class, 'user_servicio')->attach($sub->id);

        $this->admin()->get('/admin/usuarios')->assertInertia(fn (Assert $page) => $page
            ->has('catalogo', 1)
            ->where('catalogo.0.nombre', 'Citas')
            ->where('catalogo.0.subservicios.0.id', $sub->id)
            ->where('usuarios.1.nombre_completo', 'Zoe')
            ->where('usuarios.1.servicios', [$sub->id]));
    }

    #[Test]
    public function un_servicio_en_la_papelera_conserva_sus_asignaciones_pero_no_se_atiende(): void
    {
        $asesor = User::factory()->asesor()->create();
        $servicio = Servicio::factory()->create();
        $otro = Servicio::factory()->create();
        $asesor->belongsToMany(Servicio::class, 'user_servicio')->attach([$servicio->id, $otro->id]);

        $servicio->delete();
        $this->assertSame([$servicio->id, $otro->id], $this->asignados($asesor));
        $this->assertSame([$otro->id], Servicio::query()->asignadosA($asesor)->pluck('id')->all());

        // Reasignar desde la pantalla no la pierde: al restaurar el servicio, vuelve.
        $this->conSesionUnica(User::factory()->administrador()->create())
            ->put("/admin/usuarios/{$asesor->id}/servicios", ['servicios' => [$otro->id]])->assertSessionHasNoErrors();
        $this->assertSame([$servicio->id, $otro->id], $this->asignados($asesor));
        $this->put("/admin/usuarios/{$asesor->id}/servicios", ['servicios' => [$servicio->id]])->assertSessionHasErrors('servicios.0');
    }
}
