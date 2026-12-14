<?php

namespace Tests\Feature\Shared;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\EmitirTurno;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use Illuminate\Process\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\RequiresMysql;
use Tests\TestCase;

/**
 * F6-01 (P-03): concurrencia real. Varios procesos PHP independientes, cada uno con su
 * conexión a MySQL, arrancan en el mismo instante (tests/Concurrencia/trabajador.php).
 * Por eso los datos se guardan de verdad (sin la transacción de RefreshDatabase) y las
 * tablas se vacían antes y después. Solo corre con `composer test:mysql`.
 */
class ConcurrenciaTest extends TestCase
{
    use RequiresMysql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireMysql();
        Artisan::call('migrate', ['--force' => true]);
        $this->vaciar();
    }

    protected function tearDown(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->vaciar();
        }
        parent::tearDown();
    }

    #[Test]
    public function kioscos_a_la_vez_no_repiten_ni_saltan_numeros(): void
    {
        $servicio = Servicio::factory()->create(['codigo' => 'AC']);

        $salidas = $this->enParalelo(array_fill(0, 8, ['emitir', $servicio->id, 10]));

        $numeros = collect($salidas)->flatten(1)->pluck('numero')->sort()->values()->all();
        $this->assertSame(range(1, 80), $numeros);
        $this->assertSame(80, Turno::query()->distinct()->count('numero'));
    }

    #[Test]
    public function asesores_a_la_vez_no_se_llevan_el_mismo_turno_ni_dejan_alguno(): void
    {
        $servicio = Servicio::factory()->create(['codigo' => 'AC']);
        for ($i = 0; $i < 40; $i++) {
            app(EmitirTurno::class)($servicio);
        }
        $comandos = [];
        for ($i = 1; $i <= 8; $i++) {
            $asesor = $this->asesor();
            $caja = Caja::factory()->create(['numero_caja' => $i]);
            $comandos[] = ['atender', $asesor->id, $caja->id, $servicio->id];
        }

        $salidas = $this->enParalelo($comandos);

        $atendidos = collect($salidas)->flatten(1)->where('ok', true)->pluck('id');
        $this->assertCount(40, $atendidos);
        $this->assertCount(40, $atendidos->unique());
        foreach ($salidas as $salida) {
            $this->assertSame('sin_turnos', end($salida)['code'] ?? null, 'cada asesor termina cuando no quedan turnos');
        }
        $this->assertSame(40, Turno::query()->where('estado', EstadoTurno::Atendido->value)->count());
        $this->assertSame(40, DB::table('turno_llamados')->count(), 'un anuncio por turno');
    }

    #[Test]
    public function solo_un_asesor_se_queda_con_la_misma_caja(): void
    {
        $caja = Caja::factory()->create(['numero_caja' => 1]);
        $comandos = [];
        for ($i = 0; $i < 10; $i++) {
            $comandos[] = ['ocupar', $this->asesor()->id, $caja->id];
        }

        $resultados = collect($this->enParalelo($comandos))->flatten(1);

        $this->assertCount(1, $resultados->where('ok', true));
        $this->assertSame(array_fill(0, 9, 'caja_ocupada'), $resultados->where('ok', false)->pluck('code')->values()->all());
        $this->assertNotNull($caja->refresh()->asesor_activo_id);
    }

    /**
     * Asesor con una sesión vigente, para que su caja cuente como ocupada.
     */
    private function asesor(): User
    {
        $asesor = User::factory()->asesor()->create();
        $asesor->forceFill([
            'session_id' => 'sesion-'.$asesor->id,
            'session_start' => Carbon::now(),
            'last_activity' => Carbon::now(),
        ])->save();

        return $asesor;
    }

    /**
     * Lanza un trabajador por comando, todos con la misma hora de arranque, y devuelve lo
     * que escribió cada uno (una lista de resultados por trabajador).
     *
     * @param  list<list<int|string>>  $comandos
     * @return list<list<array<string, mixed>>>
     */
    private function enParalelo(array $comandos): array
    {
        // Margen para que todos terminen de arrancar Laravel antes de la señal.
        $inicio = sprintf('%.3f', microtime(true) + 4);
        $entorno = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => (string) config('database.connections.mysql.database'),
            'DB_URL' => '',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'BROADCAST_CONNECTION' => 'null',
        ];

        $resultados = Process::pool(function (Pool $pool) use ($comandos, $inicio, $entorno): void {
            foreach ($comandos as $comando) {
                $pool->path(base_path())->env($entorno)->timeout(120)
                    ->command([PHP_BINARY, 'tests/Concurrencia/trabajador.php', (string) $comando[0], $inicio, ...array_map('strval', array_slice($comando, 1))]);
            }
        })->start()->wait();

        $salidas = [];
        foreach ($resultados as $resultado) {
            $this->assertTrue($resultado->successful(), 'Un trabajador falló: '.$resultado->errorOutput().$resultado->output());
            $lineas = array_filter(array_map('trim', preg_split('/\R/', $resultado->output()) ?: []), fn (string $l) => $l !== '');
            $salida = [];
            foreach ($lineas as $linea) {
                $datos = json_decode($linea, true);
                $this->assertIsArray($datos, 'Salida inesperada de un trabajador: '.$resultado->output());
                $salida[] = $datos;
            }
            $salidas[] = $salida;
        }

        return $salidas;
    }

    private function vaciar(): void
    {
        Schema::withoutForeignKeyConstraints(function (): void {
            foreach (Schema::getTableListing(DB::connection()->getDatabaseName(), schemaQualified: false) as $tabla) {
                if ($tabla !== 'migrations') {
                    DB::table($tabla)->truncate();
                }
            }
        });
    }
}
