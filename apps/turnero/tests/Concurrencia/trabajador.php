<?php

/*
 * Proceso hijo de las pruebas de concurrencia (F6-01, P-03). Lo lanza
 * Tests\Feature\Shared\ConcurrenciaTest con la base de pruebas de MySQL; no se usa
 * en la aplicación.
 *
 *   php tests/Concurrencia/trabajador.php <accion> <inicio> <argumentos...>
 *
 * Conecta a la base, espera hasta el instante <inicio> (para que todos arranquen a la
 * vez) y escribe una línea JSON por cada resultado.
 */

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Actions\OcuparCaja;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\AtenderTurno;
use App\Modules\Queue\Actions\EmitirTurno;
use App\Modules\Queue\Actions\LlamarSiguiente;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var list<string> $argumentos */
$argumentos = $_SERVER['argv'] ?? [];
[, $accion, $inicio] = $argumentos;
$args = array_slice($argumentos, 3);
DB::connection()->getPdo();

while (microtime(true) < (float) $inicio) {
    usleep(1000);
}

$escribir = function (array $datos): void {
    fwrite(STDOUT, json_encode($datos).PHP_EOL);
};

$intentar = function (callable $paso) use ($escribir): bool {
    try {
        $escribir(['ok' => true, ...$paso()]);

        return true;
    } catch (BusinessRuleException $e) {
        $escribir(['ok' => false, 'code' => $e->errorCode]);

        return false;
    }
};

switch ($accion) {
    // emitir <servicio_id> <cuantos>
    case 'emitir':
        $servicio = Servicio::query()->findOrFail((int) $args[0]);
        for ($i = 0; $i < (int) $args[1]; $i++) {
            $intentar(fn () => ['numero' => app(EmitirTurno::class)($servicio)->numero]);
        }
        break;

        // atender <asesor_id> <caja_id> <servicio_id>: llama y atiende hasta que no queden.
    case 'atender':
        [$asesorId, $cajaId, $servicioId] = array_map('intval', $args);
        $caja = Caja::query()->findOrFail($cajaId);
        $seguir = true;
        while ($seguir) {
            $seguir = $intentar(function () use ($asesorId, $caja, $servicioId): array {
                $turno = app(LlamarSiguiente::class)($asesorId, $caja, [$servicioId]);
                app(AtenderTurno::class)($asesorId, $turno);

                return ['id' => $turno->id];
            });
        }
        break;

        // ocupar <asesor_id> <caja_id>
    case 'ocupar':
        $asesor = User::query()->findOrFail((int) $args[0]);
        $caja = Caja::query()->findOrFail((int) $args[1]);
        $intentar(fn () => ['caja' => app(OcuparCaja::class)($asesor, $caja, 'sesion-'.$asesor->id, '127.0.0.1')->id]);
        break;

    default:
        fwrite(STDERR, "Acción desconocida: {$accion}".PHP_EOL);
        exit(2);
}
