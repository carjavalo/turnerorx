<?php

namespace Tests\Feature\Sede;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F5-03 (ADR-06): cada capacidad por sede se prueba encendida y apagada, en las 16
 * combinaciones de banderas. Apagada, su ruta no existe (404) y la pantalla no la ofrece;
 * encendida, funciona sin depender de las otras.
 */
class MatrizConfiguracionTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{bool, bool, bool, bool}>
     */
    public static function combinaciones(): iterable
    {
        $nombres = [
            '0000' => 'ninguna',
            '1100' => 'perfil UBA',
            '0011' => 'perfil Fisiatría',
            '1111' => 'todas',
        ];
        for ($i = 0; $i < 16; $i++) {
            $bits = str_pad(decbin($i), 4, '0', STR_PAD_LEFT);
            $clave = "transfer={$bits[0]} recall={$bits[1]} general_queue={$bits[2]} gmail_inbox={$bits[3]}";
            yield (isset($nombres[$bits]) ? "{$nombres[$bits]}: " : '').$clave => [$bits[0] === '1', $bits[1] === '1', $bits[2] === '1', $bits[3] === '1'];
        }
    }

    #[Test]
    #[DataProvider('combinaciones')]
    public function cada_capacidad_responde_solo_a_su_bandera(bool $transfer, bool $recall, bool $general, bool $gmail): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        config([
            'turnero.features.transfer' => $transfer,
            'turnero.features.recall' => $recall,
            'turnero.features.general_queue' => $general,
            'turnero.features.gmail_inbox' => $gmail,
            // Sin credenciales de Google: la bandeja encendida avisa que falta el buzón.
            'services.gmail.client_id' => null,
            'inertia.ssr.enabled' => false,
        ]);
        $citas = Servicio::factory()->create(['codigo' => 'AC']);
        $laboratorio = Servicio::factory()->create(['codigo' => 'LB']);
        $asesor = User::factory()->asesor()->create();
        $citas->asesores()->attach($asesor);
        $laboratorio->asesores()->attach($asesor);
        $this->postJson('/kiosko/turnos', ['servicio_id' => $citas->id])->assertCreated();

        $this->conSesionUnica($asesor);
        Caja::factory()->create(['numero_caja' => 1])
            ->forceFill(['asesor_activo_id' => $asesor->id, 'session_id' => $asesor->session_id, 'fecha_asignacion' => now()])
            ->save();

        // La pantalla del asesor recibe las banderas y solo lo que corresponde.
        $this->get('/asesor')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('features', ['transfer' => $transfer, 'recall' => $recall, 'general_queue' => $general, 'gmail_inbox' => $gmail])
            ->has('destinos', $transfer ? 2 : 0)
            ->where('estacion.cola_general', fn ($cola) => $general ? $cola !== null : $cola === null));

        // Cola general: con ella se llama entre todos los servicios; sin ella, por servicio.
        $siguienteGeneral = $this->postJson('/asesor/turnos/siguiente-general');
        if ($general) {
            $siguienteGeneral->assertOk()->assertJsonPath('data.turno_actual.codigo', 'AC-001');
        } else {
            $siguienteGeneral->assertNotFound();
            $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$citas->id]])->assertOk()->assertJsonPath('data.turno_actual.codigo', 'AC-001');
        }
        $turno = (int) $this->getJson('/asesor/estado')->json('data.turno_actual.id');

        // Rellamar (pasado el mínimo entre anuncios).
        $this->travel(11)->seconds();
        $this->postJson("/asesor/turnos/{$turno}/rellamar")->assertStatus($recall ? 200 : 404);

        // Transferir.
        $this->postJson("/asesor/turnos/{$turno}/transferir", ['servicio_id' => $laboratorio->id, 'posicion' => 'ultimo'])
            ->assertStatus($transfer ? 200 : 404);

        // Bandeja de Gmail: encendida pero sin buzón conectado, pide conectarlo; el asesor escribe a mano.
        $correos = $this->getJson('/asesor/no-presencial/correos');
        $gmail ? $correos->assertConflict()->assertJsonPath('code', 'gmail_desconectado') : $correos->assertNotFound();
        $this->get('/asesor/no-presencial')->assertOk()->assertInertia(fn (Assert $p) => $p->where('bandeja', false));

        $this->conSesionUnica(User::factory()->administrador()->create());
        $this->post('/admin/gmail/conectar')->assertStatus($gmail ? 302 : 404);
        $this->get('/admin/no-presencial')->assertOk()->assertInertia(fn (Assert $p) => $gmail
            ? $p->where('gmail.configurado', false)
            : $p->where('gmail', null));
    }

    #[Test]
    public function el_comando_muestra_la_configuracion_y_avisa_lo_incompleto(): void
    {
        config([
            'turnero.sede' => ['codigo' => 'fisiatria', 'nombre' => 'Fisiatría'],
            'turnero.features.general_queue' => true,
            'turnero.features.gmail_inbox' => true,
            'services.gmail.client_id' => null,
        ]);

        $this->artisan('turnero:configuracion')
            ->expectsOutputToContain('Fisiatría (fisiatria)')
            ->expectsOutputToContain('Perfil: Fisiatría')
            ->expectsOutputToContain('GMAIL_CLIENT_ID')
            ->assertExitCode(1);

        config(['turnero.features.gmail_inbox' => false]);
        $this->artisan('turnero:configuracion')
            ->expectsOutputToContain('Perfil: personalizado')
            ->assertSuccessful();
    }
}
