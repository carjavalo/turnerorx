<?php

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

class RolTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    #[Test]
    public function el_administrador_entra_a_admin_y_no_a_la_estacion_del_asesor(): void
    {
        $this->conSesionUnica(User::factory()->administrador()->create());

        $this->get('/admin')->assertOk();
        $this->get('/asesor')->assertForbidden();
    }

    #[Test]
    public function el_asesor_entra_a_su_estacion_y_no_a_admin(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create());

        $this->get('/asesor')->assertOk();
        $this->get('/admin')->assertForbidden();
        $this->getJson('/admin')->assertForbidden()->assertJson(['success' => false, 'code' => 'forbidden']);
    }

    #[Test]
    public function un_rol_mal_escrito_en_una_ruta_es_un_error_de_programacion(): void
    {
        Route::middleware(['web', 'auth', 'rol:Admin'])->get('/_prueba/rol', fn () => 'ok');
        $this->conSesionUnica(User::factory()->administrador()->create());

        $this->withoutExceptionHandling();
        $this->expectException(InvalidArgumentException::class);

        $this->get('/_prueba/rol');
    }
}
