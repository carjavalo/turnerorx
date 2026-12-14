<?php

namespace Tests\Feature\NonPresencial;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\NonPresencial\Models\GmailConexion;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Bandeja de Gmail del canal no presencial (F4-N02, F4-N03), con Google simulado.
 */
class BandejaGmailTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        config([
            'turnero.features.gmail_inbox' => true,
            'services.gmail.client_id' => 'cliente-prueba',
            'services.gmail.client_secret' => 'secreto-prueba',
            'services.gmail.redirect_uri' => 'http://127.0.0.1:8000/admin/gmail/callback',
            // Sin SSR: con Vite encendido Inertia lo pediría por HTTP y no hay respuestas de más.
            'inertia.ssr.enabled' => false,
        ]);
        Http::preventStrayRequests();
    }

    private function conectar(?Carbon $vence = null): GmailConexion
    {
        return GmailConexion::query()->create([
            'email' => 'buzon@sede.test',
            'access_token' => 'token-vigente',
            'refresh_token' => 'token-permanente',
            'expires_at' => $vence ?? now()->addHour(),
            'activo' => true,
        ]);
    }

    private function asesorEnCaja(int $numero): User
    {
        $asesor = User::factory()->asesor()->create();
        $this->conSesionUnica($asesor);
        Caja::factory()->create(['numero_caja' => $numero])
            ->forceFill(['asesor_activo_id' => $asesor->id, 'session_id' => $asesor->session_id, 'fecha_asignacion' => now()])
            ->save();

        return $asesor;
    }

    private static function b64(string $texto): string
    {
        return rtrim(strtr(base64_encode($texto), '+/', '-_'), '=');
    }

    /**
     * Un buzón con un correo (m1) que trae HTML y un PDF adjunto.
     */
    private function simularGmail(): void
    {
        $cabeceras = [['name' => 'From', 'value' => 'Paciente <paciente@correo.test>'], ['name' => 'Subject', 'value' => 'Solicitud de cita']];
        Http::fake(function (PeticionHttp $r) use ($cabeceras) {
            $url = $r->url();

            return match (true) {
                str_starts_with($url, self::API.'/messages?') => Http::response(['messages' => [['id' => 'm1', 'threadId' => 't1']]]),
                str_contains($url, '/messages/m1?format=metadata') => Http::response([
                    'id' => 'm1', 'labelIds' => ['INBOX', 'UNREAD'], 'snippet' => 'Buenos d&iacute;as', 'internalDate' => '1796994000000',
                    'payload' => ['headers' => $cabeceras],
                ]),
                str_contains($url, '/messages/m1?format=full') => Http::response([
                    'id' => 'm1', 'internalDate' => '1796994000000',
                    'payload' => ['partId' => '', 'mimeType' => 'multipart/mixed', 'headers' => $cabeceras, 'parts' => [
                        ['partId' => '0', 'mimeType' => 'text/html', 'body' => ['data' => self::b64('<p>Necesito una cita</p>')]],
                        ['partId' => '1', 'mimeType' => 'application/pdf', 'filename' => 'orden "médica".pdf', 'body' => ['attachmentId' => 'ATT-cambia', 'size' => 2048]],
                    ]],
                ]),
                str_contains($url, '/messages/m1/attachments/ATT-cambia') => Http::response(['data' => self::b64('%PDF-prueba')]),
                str_contains($url, '/messages/nada') => Http::response(['error' => ['code' => 404]], 404),
                default => Http::response(['error' => 'inesperado: '.$url], 500),
            };
        });
    }

    #[Test]
    public function la_bandeja_marca_el_estado_y_un_correo_lo_atiende_un_solo_asesor(): void
    {
        $this->conectar();
        $this->simularGmail();
        $ana = $this->asesorEnCaja(1);

        $this->getJson('/asesor/no-presencial/correos')
            ->assertOk()
            ->assertJsonPath('data.0.asunto', 'Solicitud de cita')
            ->assertJsonPath('data.0.extracto', 'Buenos días')
            ->assertJsonPath('data.0.no_leido', true)
            ->assertJsonPath('data.0.estado', 'disponible');

        $this->get('/asesor/no-presencial')->assertInertia(fn (Assert $page) => $page->where('bandeja', true));
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'A mano'])->assertUnprocessable()->assertJsonValidationErrors('correo');
        $this->postJson('/asesor/no-presencial/iniciar', ['correo' => 'm1', 'nota' => 'Se le dio cita'])
            ->assertOk()
            ->assertJsonPath('data.actual.actividad', 'Correo: Solicitud de cita (Paciente <paciente@correo.test>) — Nota: Se le dio cita')
            ->assertJsonPath('data.actual.correo.asunto', 'Solicitud de cita');

        $this->asesorEnCaja(2);
        $this->getJson('/asesor/no-presencial/correos')
            ->assertJsonPath('data.0.estado', 'en_atencion')
            ->assertJsonPath('data.0.asesor', $ana->nombre_completo)
            ->assertJsonPath('data.0.mio', false);
        $this->postJson('/asesor/no-presencial/iniciar', ['correo' => 'm1'])
            ->assertConflict()
            ->assertJsonPath('message', "Este correo lo está atendiendo {$ana->nombre_completo}.");

        SesionNoPresencial::query()->update(['fin' => now(), 'duracion_segundos' => 30]);
        $this->getJson('/asesor/no-presencial/correos?refrescar=1')->assertJsonPath('data.0.estado', 'atendido');
        $this->postJson('/asesor/no-presencial/iniciar', ['correo' => 'm1'])->assertConflict()->assertJsonPath('code', 'correo_atendido');
        $this->assertSame(1, SesionNoPresencial::query()->count());
    }

    #[Test]
    public function el_correo_mide_la_espera_en_la_bandeja_la_atencion_y_el_total(): void
    {
        $this->conectar();
        $this->simularGmail();
        $this->asesorEnCaja(1);
        // internalDate del correo simulado (8:00 en Bogotá): la hora en que Gmail lo recibió. Se
        // guarda en la hora de la sede; en UTC la base la leería 5 horas corrida.
        $llego = Carbon::parse('2026-12-11 08:00:00', 'America/Bogota');
        $this->assertSame(1796994000000, (int) $llego->getTimestampMs());

        $this->travelTo($llego->copy()->addMinutes(25));
        $this->postJson('/asesor/no-presencial/iniciar', ['correo' => 'm1'])
            ->assertOk()
            ->assertJsonPath('data.actual.correo.recibido', $llego->toIso8601String())
            ->assertJsonPath('data.actual.correo.espera', 25 * 60)
            ->assertJsonPath('data.actual.correo.resolucion', null);

        $this->travel(10)->minutes();
        $this->postJson('/asesor/no-presencial/finalizar')
            ->assertOk()
            ->assertJsonPath('data.hoy.0.duracion', 10 * 60)
            ->assertJsonPath('data.hoy.0.correo.espera', 25 * 60)
            ->assertJsonPath('data.hoy.0.correo.resolucion', 35 * 60);

        $this->conSesionUnica(User::factory()->administrador()->create());
        $this->get('/admin/no-presencial')->assertInertia(fn (Assert $page) => $page
            ->where('cifras.correos', 1)
            ->where('cifras.correo_espera', 25 * 60)
            ->where('cifras.correo_atencion', 10 * 60)
            ->where('cifras.correo_resolucion', 35 * 60)
            ->where('terminadas.0.correo.resolucion', 35 * 60));
        $this->assertSame('2026-12-11 08:00:00', SesionNoPresencial::query()->sole()->getRawOriginal('fecha_recepcion_correo'));
    }

    #[Test]
    public function una_actividad_escrita_a_mano_no_tiene_tiempos_de_correo(): void
    {
        $this->asesorEnCaja(1);
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'Llamada'])->assertOk()->assertJsonPath('data.actual.correo', null);
        $this->postJson('/asesor/no-presencial/finalizar')->assertOk();

        $sesion = SesionNoPresencial::query()->sole();
        $this->assertNull($sesion->espera_segundos);
        $this->assertNull($sesion->resolucion_segundos);
    }

    #[Test]
    public function el_correo_se_lee_completo_y_el_adjunto_se_baja_por_su_parte(): void
    {
        $this->conectar();
        $this->simularGmail();
        $this->asesorEnCaja(1);

        $this->getJson('/asesor/no-presencial/correos/m1')
            ->assertOk()
            ->assertJsonPath('data.html', '<p>Necesito una cita</p>')
            ->assertJsonPath('data.adjuntos.0.parte', '1')
            ->assertJsonPath('data.adjuntos.0.tamano', 2048);

        $respuesta = $this->get('/asesor/no-presencial/correos/m1/adjuntos/1')->assertOk();
        $this->assertSame('%PDF-prueba', $respuesta->getContent());
        $this->assertSame('application/pdf', $respuesta->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment; filename="orden médica.pdf"', (string) $respuesta->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $respuesta->headers->get('X-Content-Type-Options'));

        $this->getJson('/asesor/no-presencial/correos/m1/adjuntos/7')->assertConflict()->assertJsonPath('code', 'adjunto_no_encontrado');
        $this->getJson('/asesor/no-presencial/correos/nada')->assertConflict()->assertJsonPath('code', 'correo_no_encontrado');
    }

    #[Test]
    public function el_token_vencido_se_renueva_y_si_google_lo_revoca_pide_reconectar(): void
    {
        $conexion = $this->conectar(vence: now()->subMinute());
        $this->asesorEnCaja(1);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::sequence()
                ->push(['access_token' => 'token-nuevo', 'expires_in' => 3599])
                ->push(['error' => 'invalid_grant'], 400),
            self::API.'/messages*' => Http::response(['messages' => []]),
        ]);

        $this->getJson('/asesor/no-presencial/correos')->assertOk()->assertJsonPath('data', []);
        Http::assertSent(fn (PeticionHttp $r) => $r->url() === 'https://oauth2.googleapis.com/token' && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'token-permanente');
        Http::assertSent(fn (PeticionHttp $r) => str_starts_with($r->url(), self::API) && $r->hasHeader('Authorization', 'Bearer token-nuevo'));
        $this->assertSame('token-nuevo', $conexion->refresh()->access_token);
        $this->assertNotSame('token-nuevo', DB::table('gmail_conexiones')->value('access_token'), 'El token se guarda cifrado.');

        $conexion->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/asesor/no-presencial/correos?refrescar=1')->assertConflict()->assertJsonPath('code', 'gmail_vencido');
    }

    #[Test]
    public function el_administrador_conecta_el_buzon_con_google_y_lo_desconecta(): void
    {
        $this->conSesionUnica(User::factory()->administrador()->create());
        $anterior = $this->conectar();

        $ida = $this->post('/admin/gmail/conectar');
        $destino = (string) $ida->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $destino);
        parse_str((string) parse_url($destino, PHP_URL_QUERY), $consulta);
        $this->assertSame(['cliente-prueba', 'offline', 'https://www.googleapis.com/auth/gmail.readonly'], [$consulta['client_id'], $consulta['access_type'], $consulta['scope']]);

        $this->get('/admin/gmail/callback?code=abc&state=otro')->assertRedirect('/admin/no-presencial')->assertInertiaFlash('error');
        Http::assertNothingSent();

        $this->post('/admin/gmail/conectar');
        $estado = (string) session('gmail_oauth_state');
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'acceso', 'refresh_token' => 'permanente', 'expires_in' => 3599, 'scope' => 'gmail.readonly']),
            self::API.'/profile' => Http::response(['emailAddress' => 'citas@sede.test']),
        ]);
        $this->get("/admin/gmail/callback?code=abc&state={$estado}")->assertRedirect('/admin/no-presencial')->assertInertiaFlash('exito', 'Buzón citas@sede.test conectado.');

        $this->assertFalse($anterior->refresh()->activo);
        $this->assertSame('citas@sede.test', GmailConexion::activa()?->email);
        $this->assertSame('permanente', GmailConexion::activa()->refresh_token);
        $this->get('/admin/no-presencial')->assertInertia(fn (Assert $page) => $page->where('gmail.email', 'citas@sede.test')->where('gmail.configurado', true));

        $this->post('/admin/gmail/desconectar')->assertRedirect('/admin/no-presencial')->assertInertiaFlash('exito');
        $this->assertNull(GmailConexion::activa());
    }

    #[Test]
    public function sin_credenciales_ni_buzon_conectado_el_asesor_escribe_la_actividad(): void
    {
        config(['services.gmail.client_id' => null]);
        $this->conSesionUnica(User::factory()->administrador()->create());
        $this->post('/admin/gmail/conectar')->assertRedirect('/admin/no-presencial')->assertInertiaFlash('error');
        $this->get('/admin/no-presencial')->assertInertia(fn (Assert $page) => $page->where('gmail.configurado', false)->where('gmail.email', null));

        $this->asesorEnCaja(1);
        $this->get('/asesor/no-presencial')->assertInertia(fn (Assert $page) => $page->where('bandeja', false));
        $this->getJson('/asesor/no-presencial/correos')->assertConflict()->assertJsonPath('code', 'gmail_desconectado');
        $this->postJson('/asesor/no-presencial/iniciar', ['actividad' => 'Llamada'])->assertOk();
    }
}
