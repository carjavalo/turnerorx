<?php

namespace Tests\Feature\Shared;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\AplazarTurno;
use App\Modules\Queue\Actions\AtenderTurno;
use App\Modules\Queue\Actions\EmitirTurno;
use App\Modules\Queue\Actions\LlamarSiguiente;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F6-01: las rutas que las pantallas consultan cada pocos segundos (TV, estación del
 * asesor, celular del paciente y tablero en vivo) hacen un número fijo de consultas a la
 * base, sin importar cuántos turnos lleve el día (sin N+1). Con 10 asesores y la TV, son
 * del orden de 10 peticiones por segundo en hosting compartido (ADR-09).
 */
class RendimientoPollingTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    /** Tope de consultas por petición; holgado, pero detecta una consulta por turno. */
    private const TOPE = 30;

    /** @var list<Servicio> */
    private array $servicios = [];

    /** @var list<array{User, Caja}> */
    private array $estaciones = [];

    #[Test]
    public function las_consultas_por_peticion_no_crecen_con_los_turnos_del_dia(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 07:00'));
        $this->armarSede(servicios: 6, asesores: 6);
        $admin = User::factory()->administrador()->create();

        $this->jornada(turnosPorServicio: 5);
        $pocos = $this->medirTodo($admin);

        $this->jornada(turnosPorServicio: 40);
        $this->assertGreaterThan(250, Turno::query()->count());
        $muchos = $this->medirTodo($admin);

        foreach ($pocos as $ruta => $consultas) {
            $this->assertLessThanOrEqual(self::TOPE, $muchos[$ruta], "{$ruta}: {$muchos[$ruta]} consultas");
            // Puede bajar (cachés ya calientes), nunca subir.
            $this->assertLessThanOrEqual($consultas, $muchos[$ruta], "{$ruta} pasó de {$consultas} a {$muchos[$ruta]} consultas al crecer el día");
        }
    }

    /**
     * @return array<string, int>
     */
    private function medirTodo(User $admin): array
    {
        [$asesor] = $this->estaciones[0];
        $turno = Turno::query()->latest('id')->firstOrFail();
        $seguimiento = URL::signedRoute('seguimiento.estado', ['turno' => $turno->id], absolute: false);

        $medidas = [];
        $medidas['tv'] = $this->contar(fn () => $this->getJson('/tv/estado')->assertOk());
        $medidas['seguimiento'] = $this->contar(fn () => $this->getJson($seguimiento)->assertOk());
        $this->conSesionUnica($asesor);
        $medidas['asesor'] = $this->contar(fn () => $this->getJson('/asesor/estado')->assertOk());
        $this->conSesionUnica($admin);
        $medidas['panel'] = $this->contar(fn () => $this->getJson('/admin/panel/estado')->assertOk());

        return $medidas;
    }

    private function contar(callable $peticion): int
    {
        $n = 0;
        DB::listen(function () use (&$n): void {
            $n++;
        });
        $peticion();
        $this->app['events']->forget('Illuminate\Database\Events\QueryExecuted');

        return $n;
    }

    private function armarSede(int $servicios, int $asesores): void
    {
        for ($i = 0; $i < $servicios; $i++) {
            $this->servicios[] = Servicio::factory()->create(['codigo' => 'S'.chr(65 + $i)]);
        }
        for ($i = 1; $i <= $asesores; $i++) {
            $asesor = User::factory()->asesor()->create();
            foreach ($this->servicios as $s) {
                $s->asesores()->attach($asesor);
            }
            $caja = Caja::factory()->create(['numero_caja' => $i]);
            $caja->forceFill(['asesor_activo_id' => $asesor->id, 'session_id' => 'sesion-'.$i, 'fecha_asignacion' => now()])->save();
            $this->estaciones[] = [$asesor, $caja];
        }
    }

    /**
     * Emite turnos (uno de cada cinco prioritario) y los asesores llaman, atienden y
     * aplazan; cada asesor termina con un turno en curso y quedan pendientes.
     */
    private function jornada(int $turnosPorServicio): void
    {
        $ids = array_map(fn (Servicio $s) => $s->id, $this->servicios);
        foreach ($this->servicios as $servicio) {
            for ($i = 0; $i < $turnosPorServicio; $i++) {
                app(EmitirTurno::class)($servicio, $i % 5 === 0 ? Prioridad::Prioritaria : Prioridad::Normal);
            }
        }

        $porAsesor = intdiv(count($this->servicios) * $turnosPorServicio, 2 * count($this->estaciones));
        foreach ($this->estaciones as $n => [$asesor, $caja]) {
            $this->terminarEnCurso($asesor->id);
            for ($i = 0; $i < $porAsesor; $i++) {
                $this->travel(1)->minutes();
                $turno = app(LlamarSiguiente::class)($asesor->id, $caja, $ids);
                ($i + $n) % 7 === 0 ? app(AplazarTurno::class)($asesor->id, $turno) : app(AtenderTurno::class)($asesor->id, $turno);
            }
            app(LlamarSiguiente::class)($asesor->id, $caja, $ids);
        }
    }

    private function terminarEnCurso(int $asesorId): void
    {
        $enCurso = Turno::query()->where('asesor_id', $asesorId)->where('estado', 'llamado')->first();
        if ($enCurso !== null) {
            app(AtenderTurno::class)($asesorId, $enCurso);
        }
    }
}
