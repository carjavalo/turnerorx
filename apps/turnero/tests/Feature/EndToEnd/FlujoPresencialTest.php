<?php

namespace Tests\Feature\EndToEnd;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F5-01: el recorrido presencial completo por HTTP, como lo vive la sede.
 *
 * Administrador arma servicio, caja y asesor → el paciente saca turnos en el kiosko →
 * el asesor entra, toma la caja, llama, aplaza, vuelve a llamar y atiende → la TV anuncia
 * con voz → el paciente sigue su turno en el celular → al salir se libera la caja → el
 * administrador ve las cifras en el tablero y en los reportes.
 *
 * Cada actor entra con su propio login (cookie de sesión), no con actingAs, para cubrir
 * también la sesión única.
 */
class FlujoPresencialTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    #[Test]
    public function un_dia_de_atencion_presencial_de_punta_a_punta(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 07:30'));
        User::factory()->administrador()->create(['nombre_usuario' => 'jefe', 'password' => 'clave-del-jefe']);

        // 1. El administrador configura la sede.
        $this->entrar('jefe', 'clave-del-jefe');
        $this->post('/admin/servicios', [
            'nombre' => 'Citas', 'codigo' => 'ac', 'descripcion' => '', 'nivel' => 'servicio', 'servicio_padre_id' => null,
            'estado' => 'activo', 'orden' => '', 'ocultar_turno' => false, 'requiere_priorizacion' => true,
        ])->assertSessionHasNoErrors();
        $this->post('/admin/cajas', ['numero_caja' => 3, 'nombre' => 'Caja 3', 'estado' => 'activa'])->assertSessionHasNoErrors();
        $this->post('/admin/usuarios', [
            'nombre_completo' => 'Ana Asesora', 'nombre_usuario' => 'ana', 'rol' => 'Asesor', 'cedula' => '', 'correo_electronico' => '',
            'password' => 'clave-de-ana', 'password_confirmation' => 'clave-de-ana',
        ])->assertSessionHasNoErrors();
        $citas = Servicio::query()->where('codigo', 'AC')->sole();
        $ana = User::query()->where('nombre_usuario', 'ana')->sole();
        $this->put("/admin/usuarios/{$ana->id}/servicios", ['servicios' => [$citas->id]])->assertSessionHasNoErrors();
        $this->post('/logout');

        // 2. La TV se enciende: todavía no hay llamados.
        $tv = $this->salir()->getJson('/tv/estado')->assertOk()->assertJsonPath('data.llamados', []);
        $desde = (int) $tv->json('data.ultimo_id');

        // 3. Dos pacientes sacan turno en el kiosko; el segundo es prioritario.
        $primero = $this->postJson('/kiosko/turnos', ['servicio_id' => $citas->id])->assertCreated()->assertJsonPath('data.codigo', 'AC-001');
        $segundo = $this->postJson('/kiosko/turnos', ['servicio_id' => $citas->id, 'prioridad' => 'prioritaria'])
            ->assertCreated()->assertJsonPath('data.codigo', 'AC-002')->assertJsonPath('data.prioritario', true);
        $this->assertStringStartsWith('<svg', (string) $segundo->json('data.qr'));

        // El segundo abre su seguimiento con el QR: tiene una persona adelante.
        $consulta = '';
        $this->get((string) $segundo->json('data.seguimiento'))->assertOk()->assertInertia(function (Assert $p) use (&$consulta) {
            $p->where('turno.codigo', 'AC-002')->where('turno.delante', 1);
            $consulta = $p->toArray()['props']['consulta'];
        });

        // 4. La asesora entra y toma la caja 3.
        $this->entrar('ana', 'clave-de-ana');
        $caja = Caja::query()->where('numero_caja', 3)->sole();
        $this->post('/asesor/caja', ['caja_id' => $caja->id])->assertSessionHasNoErrors();

        // 5. Llama: sale AC-001 (orden natural) y la TV lo anuncia con voz.
        $this->travel(4)->minutes();
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$citas->id]])->assertOk()->assertJsonPath('data.turno_actual.codigo', 'AC-001');
        $anuncio = $this->getJson("/tv/estado?desde={$desde}")->assertOk()
            ->assertJsonPath('data.llamados.0.codigo', 'AC-001')
            ->assertJsonPath('data.llamados.0.caja', 3)
            ->assertJsonPath('data.anuncios.0.codigo', 'AC-001');
        $this->assertSame(
            ['/audio/voz/frases/turno.mp3', '/audio/voz/letras/A.mp3', '/audio/voz/letras/C.mp3', '/audio/voz/numeros/1.mp3', '/audio/voz/frases/dirigirse-caja-numero.mp3', '/audio/voz/numeros/3.mp3'],
            $anuncio->json('data.anuncios.0.audio'),
        );
        $desde = (int) $anuncio->json('data.ultimo_id');
        $this->getJson($consulta)->assertJsonPath('data.estado', 'pendiente')->assertJsonPath('data.delante', 0);

        // 6. AC-001 no se presenta: lo aplaza y llama al siguiente.
        $turno1 = (int) $primero->json('data.id');
        $this->postJson("/asesor/turnos/{$turno1}/aplazar")->assertOk()->assertJsonPath('data.aplazados.0.codigo', 'AC-001');
        $this->travel(1)->minutes();
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$citas->id]])->assertOk()->assertJsonPath('data.turno_actual.codigo', 'AC-002');
        $this->getJson($consulta)->assertJsonPath('data.estado', 'llamado')->assertJsonPath('data.caja', 3);
        $this->getJson("/tv/estado?desde={$desde}")->assertJsonPath('data.anuncios.0.codigo', 'AC-002');

        // 7. Atiende AC-002 en 6 minutos; AC-001 regresa y se le vuelve a llamar y atender.
        $this->travel(6)->minutes();
        $this->postJson('/asesor/turnos/'.$segundo->json('data.id').'/atender')->assertOk()->assertJsonPath('data.atendidos_hoy', 1);
        $this->getJson($consulta)->assertJsonPath('data.estado', 'atendido');
        $this->postJson("/asesor/turnos/{$turno1}/volver-a-llamar")->assertOk()->assertJsonPath('data.turno_actual.codigo', 'AC-001');
        $this->travel(3)->minutes();
        $this->postJson("/asesor/turnos/{$turno1}/atender")->assertOk()->assertJsonPath('data.atendidos_hoy', 2)->assertJsonPath('data.turno_actual', null);
        $this->postJson('/asesor/turnos/siguiente', ['servicios' => [$citas->id]])->assertConflict()->assertJsonPath('code', 'sin_turnos');

        // 8. La asesora sale: la caja queda libre.
        $this->post('/logout');
        $this->assertNull($caja->refresh()->asesor_activo_id);

        // 9. El administrador ve el día en el tablero y en los reportes.
        $this->entrar('jefe', 'clave-del-jefe');
        $this->getJson('/admin/panel/estado')->assertOk()
            ->assertJsonPath('data.resumen.total', 2)
            ->assertJsonPath('data.resumen.atendidos', 2)
            ->assertJsonPath('data.resumen.en_espera', 0);
        $this->get('/admin/reportes?desde=2026-12-11&hasta=2026-12-11')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('metricas.resumen.total', 2)
            ->where('metricas.resumen.atendidos', 2)
            ->where('metricas.resumen.prioritarios', 1)
            ->where('metricas.por_asesor.0.nombre', 'Ana Asesora')
            ->where('metricas.por_asesor.0.atendidos', 2)
            ->where('metricas.por_asesor.0.aplazados', 1));
        $this->get('/admin/reportes/exportar/excel?desde=2026-12-11&hasta=2026-12-11')->assertOk();
    }

    /**
     * Inicia sesión por el formulario y sigue con la cookie de esa sesión.
     */
    private function entrar(string $usuario, string $clave): void
    {
        $this->salir()->post('/login', ['nombre_usuario' => $usuario, 'password' => $clave])->assertRedirect(route('inicio'));
        $this->conCookieDeSesion($this->idSesionActual());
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
