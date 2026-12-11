<?php

namespace Tests\Feature\Display;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * F4-V01: los audios incluidos alcanzan para los códigos y cajas configurados.
 */
class ValidarAudiosVozTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function pasa_con_los_audios_incluidos_y_falla_si_falta_uno(): void
    {
        Servicio::factory()->create(['codigo' => 'AC']);
        Caja::factory()->create(['numero_caja' => 12]);

        $this->artisan('voz:validar', ['--hasta' => 300])->assertSuccessful();

        Servicio::factory()->create(['codigo' => 'Ñ1']);
        $this->artisan('voz:validar', ['--hasta' => 1000])->expectsOutputToContain('numeros/1000.mp3')->assertFailed();
    }
}
