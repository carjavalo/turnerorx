<?php

namespace Tests\Feature\Shared;

use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Http\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class ApiErrorContractTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_prueba/ok', fn () => ApiResponse::success(['turno' => 'CP-001'], 'Turno creado.', 201));
        Route::post('/_prueba/validar', fn (Request $request) => $request->validate(['servicio_id' => 'required']));
        Route::get('/_prueba/regla', fn () => throw new BusinessRuleException('Ya tiene una sesión activa en otro equipo.', 'session_active'));
        Route::middleware('web')->get('/_prueba/regla-pagina', fn () => throw new BusinessRuleException('Seleccione una caja.', 'caja_required'));
        Route::middleware('web')->post('/_prueba/regla-formulario', fn () => throw new BusinessRuleException('Seleccione una caja.', 'caja_required'));
        Route::get('/_prueba/no-autenticado', fn () => throw new AuthenticationException);
        Route::get('/_prueba/prohibido', fn () => throw new AuthorizationException);
        Route::get('/_prueba/no-existe', fn () => throw new ModelNotFoundException);
        Route::get('/_prueba/fallo', fn () => throw new RuntimeException('detalle interno'));
        Route::get('/_prueba/sin-bd', fn () => throw new QueryException(
            'mysql',
            'select 1',
            [],
            new PDOException('SQLSTATE[HY000] [2002] No connection could be made because the target machine actively refused it'),
        ));
    }

    #[Test]
    public function la_respuesta_exitosa_sigue_el_contrato(): void
    {
        $this->getJson('/_prueba/ok')
            ->assertStatus(201)
            ->assertExactJson(['success' => true, 'data' => ['turno' => 'CP-001'], 'message' => 'Turno creado.']);
    }

    #[Test]
    public function la_validacion_responde_422_con_errores_por_campo(): void
    {
        $this->postJson('/_prueba/validar')
            ->assertStatus(422)
            ->assertJson(['success' => false, 'data' => null, 'code' => 'validation_failed'])
            ->assertJsonStructure(['message', 'errors' => ['servicio_id']]);
    }

    #[Test]
    public function una_regla_de_negocio_responde_con_su_mensaje_y_codigo(): void
    {
        $this->getJson('/_prueba/regla')
            ->assertStatus(409)
            ->assertExactJson([
                'success' => false,
                'data' => null,
                'message' => 'Ya tiene una sesión activa en otro equipo.',
                'code' => 'session_active',
            ]);
    }

    #[Test]
    public function los_errores_http_usan_codigo_y_mensaje_en_espanol(): void
    {
        $this->getJson('/_prueba/no-autenticado')->assertStatus(401)->assertJson(['success' => false, 'code' => 'unauthenticated']);
        $this->getJson('/_prueba/prohibido')->assertStatus(403)->assertJson(['success' => false, 'code' => 'forbidden']);
        $this->getJson('/_prueba/no-existe')->assertStatus(404)->assertJson(['success' => false, 'code' => 'not_found']);
        $this->getJson('/_prueba/ruta-inexistente')->assertStatus(404)->assertJson(['success' => false, 'code' => 'not_found']);
    }

    #[Test]
    public function un_error_inesperado_no_filtra_detalles_sin_modo_depuracion(): void
    {
        config(['app.debug' => false]);

        $response = $this->getJson('/_prueba/fallo')->assertStatus(500);

        $response->assertExactJson([
            'success' => false,
            'data' => null,
            'message' => 'Error interno del servidor.',
            'code' => 'server_error',
        ]);
        $this->assertStringNotContainsString('detalle interno', (string) $response->getContent());
    }

    #[Test]
    public function un_error_inesperado_muestra_la_excepcion_en_modo_depuracion(): void
    {
        config(['app.debug' => true]);

        $this->getJson('/_prueba/fallo')
            ->assertStatus(500)
            ->assertJsonPath('debug.message', 'detalle interno');
    }

    #[Test]
    public function sin_base_de_datos_responde_503_en_json_y_en_pagina(): void
    {
        config(['app.debug' => false]);

        $this->getJson('/_prueba/sin-bd')
            ->assertStatus(503)
            ->assertJson(['success' => false, 'code' => 'service_unavailable']);

        $this->get('/_prueba/sin-bd')
            ->assertStatus(503)
            ->assertSee('Servicio no disponible')
            ->assertDontSee('SQLSTATE');
    }

    #[Test]
    public function en_un_formulario_la_regla_de_negocio_vuelve_atras_con_el_error(): void
    {
        $this->from('/formulario')
            ->post('/_prueba/regla-formulario', ['nombre_usuario' => 'ana', 'password' => 'secreta'])
            ->assertRedirect('/formulario')
            ->assertSessionHasErrors(['caja_required' => 'Seleccione una caja.'])
            ->assertSessionHasInput('nombre_usuario', 'ana')
            ->assertSessionMissing('_old_input.password');
    }

    #[Test]
    public function en_un_get_la_regla_de_negocio_va_al_inicio_y_no_a_la_misma_url(): void
    {
        $this->from('/_prueba/regla-pagina')
            ->get('/_prueba/regla-pagina')
            ->assertRedirect(route('inicio'))
            ->assertSessionHasErrors('caja_required');
    }

    #[Test]
    public function las_paginas_normales_no_reciben_json(): void
    {
        config(['app.debug' => false]);

        $this->get('/_prueba/no-existe')
            ->assertStatus(404)
            ->assertHeader('content-type', 'text/html; charset=UTF-8');
    }
}
