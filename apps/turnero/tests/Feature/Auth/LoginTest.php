<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Modules\Auth\Models\User;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    #[Test]
    public function el_administrador_entra_y_llega_a_su_panel(): void
    {
        User::factory()->administrador()->create(['nombre_usuario' => 'admin', 'password' => 'clave-segura']);

        $this->post('/login', ['nombre_usuario' => 'admin', 'password' => 'clave-segura'])
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticated();

        $this->conCookieDeSesion($this->idSesionActual())
            ->get('/')
            ->assertRedirect(route('admin.inicio'));
    }

    #[Test]
    public function el_asesor_entra_y_llega_a_su_estacion(): void
    {
        User::factory()->asesor()->create(['nombre_usuario' => 'asesor1', 'password' => 'clave-segura']);

        $this->post('/login', ['nombre_usuario' => 'asesor1', 'password' => 'clave-segura']);

        $this->conCookieDeSesion($this->idSesionActual())
            ->get('/')
            ->assertRedirect(route('asesor.inicio'));
    }

    #[Test]
    public function el_login_regenera_la_sesion_y_la_registra_como_unica(): void
    {
        $user = User::factory()->create(['nombre_usuario' => 'asesor1', 'password' => 'clave-segura']);
        $antes = str_repeat('a', 40);

        $this->conCookieDeSesion($antes)
            ->post('/login', ['nombre_usuario' => 'asesor1', 'password' => 'clave-segura']);

        $despues = $this->idSesionActual();
        $user->refresh();

        $this->assertNotSame($antes, $despues);
        $this->assertSame($despues, $user->session_id);
        $this->assertNotNull($user->session_start);
        $this->assertNotNull($user->last_activity);
        $this->assertSame('127.0.0.1', $user->last_ip);
    }

    #[Test]
    public function el_login_por_json_responde_con_el_contrato(): void
    {
        User::factory()->asesor()->create([
            'nombre_usuario' => 'asesor1',
            'nombre_completo' => 'Ana Gómez',
            'password' => 'clave-segura',
        ]);

        $this->postJson('/login', ['nombre_usuario' => 'asesor1', 'password' => 'clave-segura'])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => ['nombre_completo' => 'Ana Gómez', 'rol' => 'Asesor', 'redirect' => route('inicio')],
                'message' => 'Sesión iniciada.',
            ]);
    }

    #[Test]
    public function credenciales_incorrectas_no_dicen_cual_campo_fallo(): void
    {
        User::factory()->create(['nombre_usuario' => 'asesor1', 'password' => 'clave-segura']);

        $this->post('/login', ['nombre_usuario' => 'asesor1', 'password' => 'otra'])
            ->assertSessionHasErrors(['nombre_usuario' => 'Usuario o contraseña incorrectos.']);
        $this->post('/login', ['nombre_usuario' => 'no-existe', 'password' => 'clave-segura'])
            ->assertSessionHasErrors(['nombre_usuario' => 'Usuario o contraseña incorrectos.']);

        $this->assertGuest();
    }

    #[Test]
    public function los_campos_son_obligatorios(): void
    {
        $this->postJson('/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nombre_usuario', 'password']);
    }

    #[Test]
    public function tras_cinco_intentos_fallidos_se_bloquea_temporalmente(): void
    {
        User::factory()->create(['nombre_usuario' => 'asesor1', 'password' => 'clave-segura']);

        for ($i = 0; $i < LoginRequest::MAX_INTENTOS; $i++) {
            $this->post('/login', ['nombre_usuario' => 'asesor1', 'password' => 'mala']);
        }

        $this->post('/login', ['nombre_usuario' => 'asesor1', 'password' => 'clave-segura'])
            ->assertSessionHasErrors('nombre_usuario');

        $this->assertGuest();
        $this->assertStringStartsWith('Demasiados intentos', (string) session('errors')?->first('nombre_usuario'));
    }

    #[Test]
    public function el_logout_libera_la_sesion_unica_y_emite_el_evento(): void
    {
        Event::fake([Logout::class]);
        $user = User::factory()->asesor()->create();

        $this->conSesionUnica($user)->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest();
        Event::assertDispatched(Logout::class);
        $user->refresh();
        $this->assertNull($user->session_id);
        $this->assertNull($user->last_activity);
    }

    #[Test]
    public function un_usuario_autenticado_que_abre_login_va_a_su_inicio(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create())
            ->get('/login')
            ->assertRedirect(route('inicio'));
    }

    #[Test]
    public function un_invitado_no_entra_a_las_zonas_protegidas(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
        $this->get('/asesor')->assertRedirect(route('login'));
        $this->getJson('/asesor')->assertStatus(401)->assertJson(['code' => 'unauthenticated']);
    }
}
