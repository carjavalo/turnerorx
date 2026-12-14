<?php

namespace Tests\Feature\Shared;

use App\Shared\Features\Feature;
use App\Shared\Features\FeatureFlags;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FeatureFlagsTest extends TestCase
{
    #[Test]
    public function todas_las_banderas_arrancan_apagadas(): void
    {
        $this->assertSame([
            'transfer' => false,
            'recall' => false,
            'general_queue' => false,
            'gmail_inbox' => false,
        ], app(FeatureFlags::class)->all());
    }

    #[Test]
    public function cada_bandera_lee_su_propia_configuracion(): void
    {
        config(['turnero.features.recall' => true]);

        $flags = app(FeatureFlags::class);

        $this->assertTrue($flags->enabled(Feature::Recall));
        $this->assertFalse($flags->enabled(Feature::Transfer));
    }

    #[Test]
    public function cada_caso_del_enum_tiene_su_clave_en_la_configuracion(): void
    {
        $keys = array_keys((array) config('turnero.features'));
        sort($keys);

        $cases = array_map(fn (Feature $feature): string => $feature->value, Feature::cases());
        sort($cases);

        $this->assertSame($cases, $keys);
    }

    #[Test]
    public function la_zona_horaria_es_la_de_las_sedes(): void
    {
        $this->assertSame('America/Bogota', config('app.timezone'));
        $this->assertSame('America/Bogota', date_default_timezone_get());
    }

    #[Test]
    public function una_ruta_con_bandera_apagada_responde_404_y_encendida_responde(): void
    {
        Route::middleware('feature:transfer')->get('/_prueba/transferir', fn () => 'ok');

        $this->get('/_prueba/transferir')->assertNotFound();

        config(['turnero.features.transfer' => true]);

        $this->get('/_prueba/transferir')->assertOk()->assertSee('ok');
    }

    #[Test]
    public function una_bandera_desconocida_es_un_error_de_programacion(): void
    {
        Route::middleware('feature:no_existe')->get('/_prueba/desconocida', fn () => 'ok');

        $this->withoutExceptionHandling();
        $this->expectException(InvalidArgumentException::class);

        $this->get('/_prueba/desconocida');
    }
}
