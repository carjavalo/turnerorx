<?php

namespace Tests\Feature\Admin;

use App\Modules\Auth\Actions\EliminarUsuario;
use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-C02: CRUD de usuarios.
 */
class UsuariosTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->administrador()->create(['nombre_usuario' => 'jefe']);
    }

    private function comoAdmin(): static
    {
        return $this->conSesionUnica($this->admin);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return [
            'nombre_completo' => 'Ana Gómez',
            'nombre_usuario' => 'agomez',
            'rol' => 'Asesor',
            'cedula' => '',
            'correo_electronico' => '',
            'password' => 'clave-segura',
            'password_confirmation' => 'clave-segura',
            ...$cambios,
        ];
    }

    #[Test]
    public function lista_usuarios_sin_exponer_datos_de_sesion(): void
    {
        $this->comoAdmin()->get('/admin/usuarios')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Usuarios/Index')
            ->has('usuarios', 1, fn (Assert $u) => $u
                ->where('nombre_usuario', 'jefe')
                ->where('es_actual', true)
                ->where('en_linea', true)
                ->missing('session_id')
                ->missing('password')
                ->etc()));
    }

    #[Test]
    public function crea_un_usuario_con_contrasena_obligatoria(): void
    {
        $this->comoAdmin()->post('/admin/usuarios', $this->datos(['password' => '', 'password_confirmation' => '']))
            ->assertSessionHasErrors('password');

        $this->comoAdmin()->post('/admin/usuarios', $this->datos(['password' => 'corta', 'password_confirmation' => 'corta']))
            ->assertSessionHasErrors('password');

        $this->comoAdmin()->post('/admin/usuarios', $this->datos())
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('exito', 'Usuario «agomez» creado.');

        $usuario = User::query()->where('nombre_usuario', 'agomez')->firstOrFail();
        $this->assertTrue(Hash::check('clave-segura', $usuario->password));
        $this->assertNull($usuario->cedula);
        $this->assertSame(Rol::Asesor, $usuario->rol);
    }

    #[Test]
    public function usuario_cedula_y_correo_no_se_repiten(): void
    {
        User::factory()->create(['nombre_usuario' => 'agomez', 'cedula' => '123', 'correo_electronico' => 'a@huv.test']);

        $this->comoAdmin()->post('/admin/usuarios', $this->datos(['cedula' => '123', 'correo_electronico' => 'a@huv.test']))
            ->assertSessionHasErrors(['nombre_usuario', 'cedula', 'correo_electronico']);

        $this->comoAdmin()->post('/admin/usuarios', $this->datos(['nombre_usuario' => 'con espacio']))
            ->assertSessionHasErrors('nombre_usuario');
    }

    #[Test]
    public function editar_sin_contrasena_conserva_la_actual(): void
    {
        $usuario = User::factory()->asesor()->create(['password' => 'original-123']);

        $this->comoAdmin()->put("/admin/usuarios/{$usuario->id}", $this->datos(['nombre_usuario' => $usuario->nombre_usuario, 'password' => '', 'password_confirmation' => '']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('original-123', (string) $usuario->fresh()?->password));
        $this->assertSame('Ana Gómez', $usuario->fresh()?->nombre_completo);
    }

    #[Test]
    public function cambiar_la_contrasena_o_el_rol_cierra_la_sesion_abierta_de_esa_persona(): void
    {
        $usuario = User::factory()->asesor()->create();
        $usuario->forceFill(['session_id' => 'sesion-de-ana', 'last_activity' => now()])->save();

        $this->comoAdmin()->put("/admin/usuarios/{$usuario->id}", $this->datos(['nombre_usuario' => $usuario->nombre_usuario, 'password' => 'otra-clave-1', 'password_confirmation' => 'otra-clave-1']))
            ->assertSessionHasNoErrors();

        $this->assertNull($usuario->fresh()?->session_id);
    }

    #[Test]
    public function cambiar_solo_el_nombre_no_cierra_la_sesion(): void
    {
        $usuario = User::factory()->asesor()->create();
        $usuario->forceFill(['session_id' => 'sesion-de-ana', 'last_activity' => now()])->save();

        $this->comoAdmin()->put("/admin/usuarios/{$usuario->id}", $this->datos(['nombre_usuario' => $usuario->nombre_usuario, 'password' => '', 'password_confirmation' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame('sesion-de-ana', $usuario->fresh()?->session_id);
    }

    #[Test]
    public function no_puede_quitarse_su_rol_ni_eliminarse_a_si_mismo(): void
    {
        User::factory()->administrador()->create();

        $this->comoAdmin()->put("/admin/usuarios/{$this->admin->id}", $this->datos(['nombre_usuario' => 'jefe', 'rol' => 'Asesor', 'password' => '', 'password_confirmation' => '']))
            ->assertSessionHasErrors('rol_propio');
        $this->assertSame(Rol::Administrador, $this->admin->fresh()?->rol);

        $this->comoAdmin()->delete("/admin/usuarios/{$this->admin->id}")->assertSessionHasErrors('usuario_propio');
        $this->assertModelExists($this->admin);
    }

    #[Test]
    public function elimina_a_otro_usuario(): void
    {
        $usuario = User::factory()->asesor()->create();

        $this->comoAdmin()->delete("/admin/usuarios/{$usuario->id}")
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('exito');

        $this->assertModelMissing($usuario);
    }

    #[Test]
    public function la_regla_del_ultimo_administrador_se_aplica_en_la_accion(): void
    {
        // Única forma de llegar al último administrador sin ser uno mismo: la acción directa.
        $otro = User::factory()->asesor()->create();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Debe quedar al menos un administrador.');

        app(EliminarUsuario::class)($this->admin, $otro);
    }

    #[Test]
    public function un_asesor_no_administra_usuarios(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create())->get('/admin/usuarios')->assertForbidden();
    }
}
