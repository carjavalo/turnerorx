<?php

namespace Tests\Feature\Reporting;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\TipoRegistro;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Models\TurnoHistorial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Métricas (F4-R01), tablero en vivo y reportes históricos (F4-R02).
 */
class ReportesTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private Servicio $citas;

    private Servicio $caja;

    private User $asesor;

    private Caja $ventanilla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->citas = Servicio::factory()->create(['codigo' => 'AC', 'nombre' => 'Citas']);
        $this->caja = Servicio::factory()->create(['codigo' => 'CJ', 'nombre' => 'Caja']);
        $this->asesor = User::factory()->asesor()->create(['nombre_completo' => 'Ana Asesora']);
        $this->ventanilla = Caja::factory()->create(['numero_caja' => 4]);
    }

    /**
     * Turno sacado a la hora actual; si se llamó, `$espera` segundos después.
     *
     * @param  array<string, mixed>  $extra
     */
    private function turno(Servicio $servicio, int $numero, EstadoTurno $estado, ?int $espera = null, ?int $duracion = null, array $extra = []): Turno
    {
        return Turno::factory()->create([
            'servicio_id' => $servicio->id,
            'numero' => $numero,
            'estado' => $estado,
            'asesor_id' => $espera === null ? null : $this->asesor->id,
            'caja_id' => $espera === null ? null : $this->ventanilla->id,
            'fecha_llamado' => $espera === null ? null : now()->addSeconds($espera),
            'duracion_atencion' => $duracion,
            ...$extra,
        ]);
    }

    /**
     * Dos días: el 10 se sacan dos de Citas (uno atendido); el 11, dos de Caja (uno
     * atendido y uno prioritario en espera), una transferencia y una actividad no presencial.
     */
    private function sembrarDosDias(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 08:00'));
        $this->turno($this->citas, 1, EstadoTurno::Atendido, espera: 600, duracion: 120);
        $this->turno($this->citas, 2, EstadoTurno::Pendiente);

        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $b1 = $this->turno($this->caja, 1, EstadoTurno::Atendido, espera: 1200, duracion: 240);
        TurnoHistorial::registrar($b1, TipoRegistro::Actualizacion, ['transferencia' => [
            'desde' => $this->caja->id, 'hacia' => $this->citas->id, 'asesor_id' => $this->asesor->id, 'caja_id' => $this->ventanilla->id, 'posicion' => 'ultimo', 'duracion' => 30,
        ]]);
        $this->travelTo(Carbon::parse('2026-12-11 10:00'));
        $this->turno($this->caja, 2, EstadoTurno::Pendiente, extra: ['prioridad' => 5]);
        SesionNoPresencial::query()->create(['user_id' => $this->asesor->id, 'actividad' => 'Llamada', 'inicio' => now(), 'fin' => now()->addMinutes(5), 'duracion_segundos' => 300]);
        // Dos correos: llegaron, esperaron en la bandeja, se atendieron.
        foreach ([['m1', 600, 120], ['m2', 1800, 360]] as [$id, $espera, $atencion]) {
            SesionNoPresencial::query()->create([
                'user_id' => $this->asesor->id, 'actividad' => "Correo {$id}", 'gmail_message_id' => $id, 'asunto' => "Asunto {$id}",
                'fecha_recepcion_correo' => now()->subSeconds($espera), 'inicio' => now(), 'fin' => now()->addSeconds($atencion),
                'duracion_segundos' => $atencion, 'espera_segundos' => $espera, 'resolucion_segundos' => $espera + $atencion,
            ]);
            $this->travel(1)->minutes();
        }
    }

    #[Test]
    public function los_reportes_calculan_las_metricas_del_rango(): void
    {
        $this->sembrarDosDias();
        $this->conSesionUnica(User::factory()->administrador()->create());

        $this->get('/admin/reportes?desde=2026-12-10&hasta=2026-12-11')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Reportes/Index')
            ->where('metricas.resumen.total', 4)
            ->where('metricas.resumen.atendidos', 2)
            ->where('metricas.resumen.en_espera', 2)
            ->where('metricas.resumen.prioritarios', 1)
            ->where('metricas.resumen.porcentaje_atendidos', 50)
            ->where('metricas.resumen.espera_promedio', 900)
            ->where('metricas.resumen.atencion_promedio', 180)
            ->where('metricas.resumen.atencion_total', 360)
            ->where('metricas.resumen.transferidos', 1)
            ->where('metricas.por_dia', [['dia' => '2026-12-10', 'total' => 2, 'atendidos' => 1], ['dia' => '2026-12-11', 'total' => 2, 'atendidos' => 1]])
            ->where('metricas.por_hora', [['hora' => 8, 'total' => 2], ['hora' => 9, 'total' => 1], ['hora' => 10, 'total' => 1]])
            ->where('metricas.por_dia_semana.3.total', 2)
            ->where('metricas.por_servicio.0.espera_promedio', fn ($v) => in_array($v, [600, 1200], true))
            ->where('metricas.por_asesor.0.nombre', 'Ana Asesora')
            ->where('metricas.por_asesor.0.atendidos', 2)
            ->where('metricas.por_asesor.0.transferidos', 1)
            ->where('metricas.no_presencial.sesiones', 3)
            ->where('metricas.no_presencial.correos', 2)
            ->where('metricas.no_presencial.por_asesor.0.total_segundos', 780)
            ->where('metricas.no_presencial.por_asesor.0.correos', 2)
            ->where('metricas.no_presencial.por_asesor.0.resolucion_promedio', 1440)
            ->where('metricas.no_presencial.correo', ['espera_promedio' => 1200, 'atencion_promedio' => 240, 'resolucion_promedio' => 1440, 'resolucion_maxima' => 2160])
            // Correo por correo, el más reciente primero.
            ->has('metricas.no_presencial.correos_detalle', 2)
            ->where('metricas.no_presencial.correos_detalle.0.asunto', 'Asunto m2')
            ->where('metricas.no_presencial.correos_detalle.0.asesor', 'Ana Asesora')
            ->where('metricas.no_presencial.correos_detalle.0.atencion', 360)
            ->where('metricas.no_presencial.correos_detalle.0.resolucion', 2160)
            ->where('metricas.no_presencial.correos_detalle.1.asunto', 'Asunto m1')
            ->has('opciones.asesores', 1));

        $this->get("/admin/reportes?desde=2026-12-10&hasta=2026-12-11&servicios[]={$this->citas->id}")->assertInertia(fn (Assert $page) => $page
            ->where('filtro.servicios', [$this->citas->id])
            ->where('metricas.resumen.total', 2)
            ->where('metricas.resumen.transferidos', 0));
    }

    #[Test]
    public function por_defecto_muestra_los_ultimos_siete_dias_y_valida_el_rango(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $this->conSesionUnica(User::factory()->administrador()->create());

        $this->get('/admin/reportes')->assertInertia(fn (Assert $page) => $page
            ->where('filtro.desde', '2026-12-05')
            ->where('filtro.hasta', '2026-12-11')
            ->has('metricas.por_dia', 7)
            ->where('metricas.por_hora', []));

        $this->get('/admin/reportes?desde=2026-12-11&hasta=2026-12-01')->assertRedirect()->assertSessionHasErrors('hasta');
        $this->get('/admin/reportes?desde=2020-01-01&hasta=2026-12-11')->assertInertia(fn (Assert $page) => $page->where('filtro.desde', '2025-12-11'));
    }

    #[Test]
    public function el_tablero_en_vivo_muestra_las_cajas_y_la_espera_de_hoy(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:00'));
        $this->conSesionUnica($this->asesor);
        $this->ventanilla->forceFill(['asesor_activo_id' => $this->asesor->id, 'session_id' => $this->asesor->session_id, 'fecha_asignacion' => now()])->save();
        $this->turno($this->citas, 1, EstadoTurno::Llamado, espera: 0);
        $this->turno($this->citas, 2, EstadoTurno::Pendiente);
        $this->getJson('/admin/panel/estado')->assertForbidden();

        $this->conSesionUnica(User::factory()->administrador()->create());
        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Inicio')
            ->where('panel.cajas.0.numero', 4)
            ->where('panel.cajas.0.asesor', 'Ana Asesora')
            ->where('panel.cajas.0.turno.codigo', 'AC-001')
            ->where('panel.espera.0.pendientes', 1)
            ->where('panel.resumen.en_atencion', 1));

        SesionNoPresencial::query()->create(['user_id' => $this->asesor->id, 'actividad' => 'Correo', 'inicio' => now()]);
        $this->getJson('/admin/panel/estado')->assertOk()->assertJsonPath('data.cajas.0.no_presencial', 'Correo');
    }
}
