<?php

namespace Tests\Feature\Shared;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Línea base de seguridad (ADR-05, P-08): el heredado anulaba la verificación CSRF
 * (UBA-F-001) y usaba SameSite=None sin Secure (UBA-F-003).
 */
class CsrfAndCookiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Laravel omite la verificación CSRF durante las pruebas; aquí se activa la real.
        $this->app->bind(PreventRequestForgery::class, StrictRequestForgery::class);

        Route::middleware('web')->post('/_prueba/formulario', fn () => 'guardado');
        Route::middleware('web')->get('/_prueba/pagina', fn () => 'pagina');
    }

    #[Test]
    public function ninguna_ruta_esta_excluida_de_la_verificacion(): void
    {
        $neverVerify = new ReflectionProperty(PreventRequestForgery::class, 'neverVerify');

        $this->assertSame([], $neverVerify->getValue());
    }

    #[Test]
    public function un_post_sin_token_se_rechaza_con_419(): void
    {
        $this->post('/_prueba/formulario')->assertStatus(419);
    }

    #[Test]
    public function un_post_desde_otro_sitio_sin_token_se_rechaza(): void
    {
        $this->withHeader('Sec-Fetch-Site', 'cross-site')
            ->post('/_prueba/formulario')
            ->assertStatus(419);
    }

    #[Test]
    public function un_post_con_token_valido_se_acepta(): void
    {
        $this->withSession(['_token' => 'token-de-prueba'])
            ->post('/_prueba/formulario', ['_token' => 'token-de-prueba'])
            ->assertOk()
            ->assertSee('guardado');
    }

    #[Test]
    public function un_post_del_mismo_origen_se_acepta_por_cabecera_del_navegador(): void
    {
        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post('/_prueba/formulario')
            ->assertOk();
    }

    #[Test]
    public function la_cookie_de_sesion_es_lax_y_httponly_y_secure_depende_del_entorno(): void
    {
        config(['session.driver' => 'cookie']);

        $cookie = $this->sessionCookieFrom($this->get('/_prueba/pagina')->headers->all('set-cookie'));

        $this->assertStringContainsStringIgnoringCase('samesite=lax', $cookie);
        $this->assertStringContainsStringIgnoringCase('httponly', $cookie);
        $this->assertStringNotContainsStringIgnoringCase('secure', $cookie);

        config(['session.secure' => true]);

        $secureCookie = $this->sessionCookieFrom($this->get('/_prueba/pagina')->headers->all('set-cookie'));

        $this->assertStringContainsStringIgnoringCase('; secure', $secureCookie);
        $this->assertStringContainsStringIgnoringCase('samesite=lax', $secureCookie);
    }

    #[Test]
    public function la_configuracion_por_defecto_no_usa_samesite_none(): void
    {
        $this->assertSame('lax', config('session.same_site'));
        $this->assertTrue(config('session.http_only'));
    }

    /**
     * @param  list<string|null>  $cookies
     */
    private function sessionCookieFrom(array $cookies): string
    {
        $name = (string) config('session.cookie');

        foreach ($cookies as $cookie) {
            if (is_string($cookie) && str_starts_with($cookie, $name.'=')) {
                return $cookie;
            }
        }

        $this->fail("No se envió la cookie de sesión {$name}.");
    }
}

/**
 * Igual que la de Laravel, pero sin la excepción que la desactiva en pruebas.
 */
class StrictRequestForgery extends PreventRequestForgery
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
