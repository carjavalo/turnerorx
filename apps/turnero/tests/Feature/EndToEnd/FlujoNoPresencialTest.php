<?php

namespace Tests\Feature\EndToEnd;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F5-02: el recorrido no presencial completo por HTTP, con la bandeja de Gmail encendida
 * y Google simulado.
 *
 * El administrador conecta el buzón → la asesora entra, toma la caja y atiende un correo
 * (mientras tanto no puede llamar turnos y el administrador la ve fuera de la ventanilla)
 * → vuelve, atiende un turno presencial → empieza otro correo y cierra sesión sin
 * terminarlo (se cierra solo) → el administrador ve las cifras en el panel no presencial
 * y en los reportes.
 */
class FlujoNoPresencialTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    #[Test]
    public function un_dia_de_atencion_no_presencial_de_punta_a_punta(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 07:30'));
        config([
            'turnero.features.gmail_inbox' => true,
            'services.gmail.client_id' => 'cliente-prueba',
            'services.gmail.client_secret' => 'secreto-prueba',
            'services.gmail.redirect_uri' => 'http://127.0.0.1:8000/admin/gmail/callback',
            'inertia.ssr.enabled' => false,
        ]);
        Http::preventStrayRequests();
        $this->simularGoogle();

        User::factory()->administrador()->create(['nombre_usuario' => 'jefe', 'password' => 'clave-del-jefe', 'nombre_completo' => 'Jefe de Sede']);
        $ana = User::factory()->asesor()->create(['nombre_usuario' => 'ana', 'password' => 'clave-de-ana', 'nombre_completo' => 'Ana Asesora']);
        $citas = Servicio::factory()->create(['codigo' => 'AC', 'nombre' => 'Citas']);
        $citas->asesores()->attach($ana);
        $caja = Caja::factory()->create(['numero_caja' => 2]);

        // 1. El administrador conecta el buzón de la sede con Google.
        $sesionJefe = $this->entrar('jefe', 'clave-del-jefe');
        $destino = (string) $this->post('/admin/gmail/conectar')->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $destino);
        $estado = (string) session('gmail_oauth_state');
        $this->get("/admin/gmail/callback?code=abc&state={$estado}")
            ->assertRedirect('/admin/no-presencial')
            ->assertInertiaFlash('exito', 'Buzón citas@sede.test conectado.');

        // 2. Llega un paciente presencial mientras la asesora todavía no ha entrado.
        $this->salir()->postJson('/kiosko/turnos', ['servicio_id' => $citas->id])->assertCreated()->assertJsonPath('data.codigo', 'AC-001');

        // 3. La asesora entra, toma la caja y abre la bandeja.
        $sesionAna = $this->entrar('ana', 'clave-de-ana');
        $this->post('/asesor/caja', ['caja_id' => $caja->id])->assertSessionHasNoErrors();
        $this->get('/asesor/no-presencial')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Asesor/NoPresencial')->where('tieneCaja', true)->where('bandeja', true));
        $this->getJson('/asesor/no-presencial/correos')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.asunto', 'Solicitud de cita')
            ->assertJsonPath('data.0.estado', 'disponible');

        // 4. Lee el correo y lo atiende con una nota; con la bandeja encendida no se escribe a mano.
        $this->getJson('/asesor/no-presencial/correos/m1')->assertOk()->assertJsonPath('data.html', '<p>Necesito una cita</p>');
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'A mano'])->assertUnprocessable()->assertJsonValidationErrors('correo');
        $this->postJson('/asesor/no-presencial/iniciar', ['correo' => 'm1', 'nota' => 'Se le dio cita'])->assertOk()
            ->assertJsonPath('data.actual.correo.asunto', 'Solicitud de cita');

        // Fuera de la ventanilla no llama turnos.
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$citas->id]])->assertConflict()->assertJsonPath('code', 'en_no_presencial');

        // 5. El administrador la ve atendiendo el correo.
        $this->travel(2)->minutes();
        $this->volverA($sesionJefe);
        $this->get('/admin/sesiones')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('sesiones', fn (Collection $sesiones) => $sesiones->contains(fn (array $s) => $s['usuario'] === 'ana'
                && $s['caja'] === 'Caja 2'
                && str_starts_with((string) $s['no_presencial'], 'Correo: Solicitud de cita'))));
        $this->get('/admin/no-presencial')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('activas', 1)->where('activas.0.asesor', 'Ana Asesora')->where('gmail.email', 'citas@sede.test'));

        // 6. Termina a los 5 minutos: el correo queda atendido y vuelve a llamar turnos.
        $this->travel(3)->minutes();
        $this->volverA($sesionAna);
        $this->postJson('/asesor/no-presencial/finalizar')->assertOk()
            ->assertJsonPath('data.actual', null)
            ->assertJsonPath('data.total_segundos', 300);
        $this->getJson('/asesor/no-presencial/correos?refrescar=1')
            ->assertJsonPath('data.0.estado', 'atendido')
            ->assertJsonPath('data.1.estado', 'disponible');
        $turno = $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$citas->id]])->assertOk()
            ->assertJsonPath('data.turno_actual.codigo', 'AC-001');
        $this->travel(4)->minutes();
        $this->postJson('/asesor/turnos/'.$turno->json('data.turno_actual.id').'/atender')->assertOk()->assertJsonPath('data.atendidos_hoy', 1);

        // 7. Empieza el segundo correo y cierra sesión sin terminarlo: se cierra solo y libera la caja.
        $this->postJson('/asesor/no-presencial/iniciar', ['correo' => 'm2'])->assertOk();
        $this->travel(1)->minutes();
        $this->post('/logout');
        $this->assertNull($caja->refresh()->asesor_activo_id);
        $this->assertSame(0, SesionNoPresencial::query()->abiertas()->count());
        $this->assertSame(60, SesionNoPresencial::query()->where('gmail_message_id', 'm2')->value('duracion_segundos'));

        // 8. El administrador ve el día en el panel no presencial y en los reportes.
        $this->volverA($sesionJefe);
        $this->get('/admin/no-presencial')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('activas', 0)
            ->where('cifras.sesiones', 2)
            ->where('cifras.total_segundos', 360));
        $this->get('/admin/reportes?desde=2026-12-11&hasta=2026-12-11')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('metricas.resumen.atendidos', 1)
            ->where('metricas.no_presencial.sesiones', 2)
            ->where('metricas.no_presencial.correos', 2)
            ->where('metricas.no_presencial.total_segundos', 360)
            ->where('metricas.no_presencial.por_asesor.0.nombre', 'Ana Asesora'));
        $this->get('/admin/reportes/exportar/excel?desde=2026-12-11&hasta=2026-12-11')->assertOk();
    }

    /**
     * Google simulado: el intercambio de OAuth y un buzón con dos correos.
     */
    private function simularGoogle(): void
    {
        $cabeceras = fn (string $asunto, string $de) => [['name' => 'From', 'value' => $de], ['name' => 'Subject', 'value' => $asunto]];
        $correos = [
            'm1' => $cabeceras('Solicitud de cita', 'Paciente Uno <uno@correo.test>'),
            'm2' => $cabeceras('Cambio de fecha', 'Paciente Dos <dos@correo.test>'),
        ];

        Http::fake(function (PeticionHttp $r) use ($correos) {
            $url = $r->url();
            foreach ($correos as $id => $c) {
                if (str_contains($url, "/messages/{$id}?")) {
                    return Http::response([
                        'id' => $id, 'labelIds' => ['INBOX', 'UNREAD'], 'snippet' => 'Buenos días', 'internalDate' => '1796994000000',
                        'payload' => ['partId' => '', 'mimeType' => 'text/html', 'headers' => $c,
                            'body' => ['data' => rtrim(strtr(base64_encode('<p>Necesito una cita</p>'), '+/', '-_'), '=')]],
                    ]);
                }
            }

            return match (true) {
                $url === 'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'acceso', 'refresh_token' => 'permanente', 'expires_in' => 3599]),
                $url === self::API.'/profile' => Http::response(['emailAddress' => 'citas@sede.test']),
                str_starts_with($url, self::API.'/messages?') => Http::response(['messages' => [['id' => 'm1', 'threadId' => 't1'], ['id' => 'm2', 'threadId' => 't2']]]),
                default => Http::response(['error' => 'inesperado: '.$url], 500),
            };
        });
    }

    /**
     * Inicia sesión por el formulario y devuelve el id de esa sesión.
     */
    private function entrar(string $usuario, string $clave): string
    {
        $this->salir()->post('/login', ['nombre_usuario' => $usuario, 'password' => $clave])->assertRedirect(route('inicio'));
        $id = $this->idSesionActual();
        $this->conCookieDeSesion($id);

        return $id;
    }

    /**
     * Vuelve al equipo de alguien que ya inició sesión (su cookie).
     */
    private function volverA(string $sesion): void
    {
        $this->salir();
        $this->conCookieDeSesion($sesion);
    }

    /**
     * Deja el cliente sin usuario (como otro equipo).
     */
    private function salir(): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this->withCookie((string) config('session.cookie'), '');
    }
}
