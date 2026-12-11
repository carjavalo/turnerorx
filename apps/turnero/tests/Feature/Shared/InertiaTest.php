<?php

namespace Tests\Feature\Shared;

use App\Http\Middleware\HandleInertiaRequests;
use App\Shared\Features\Feature;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * F2-01: Inertia está montado y comparte los datos de la sede con todas las páginas.
 */
class InertiaTest extends TestCase
{
    #[Test]
    public function la_pagina_de_estilo_se_renderiza_con_inertia(): void
    {
        config(['turnero.sede.codigo' => 'UBA', 'turnero.sede.nombre' => 'Unidad Básica de Atención']);

        $this->get('/_estilo')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dev/Estilo')
                ->where('sede.codigo', 'UBA')
                ->where('sede.nombre', 'Unidad Básica de Atención'));
    }

    #[Test]
    public function una_visita_inertia_recibe_json_de_pagina_y_no_el_contrato_de_api(): void
    {
        $version = app(HandleInertiaRequests::class)->version(request());

        $this->get('/_estilo', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version])
            ->assertOk()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Dev/Estilo');
    }

    #[Test]
    public function la_pagina_de_estilo_no_existe_en_produccion(): void
    {
        $this->app['env'] = 'production';
        Route::setRoutes(new RouteCollection);

        require base_path('routes/web.php');
        Route::getRoutes()->refreshNameLookups();

        $this->assertTrue(Route::has('login'));
        $this->assertFalse(Route::has('dev.estilo'));
    }

    #[Test]
    public function las_banderas_y_los_intervalos_de_polling_llegan_a_todas_las_paginas(): void
    {
        config([
            'turnero.features.transfer' => true,
            'turnero.features.general_queue' => false,
            'turnero.polling.tv_seconds' => 3,
        ]);

        $this->get('/login')->assertInertia(fn (Assert $page) => $page
            ->where('features.transfer', true)
            ->where('features.general_queue', false)
            ->where('features.recall', false)
            ->where('features.gmail_inbox', false)
            ->where('polling.tv', 3));
    }

    #[Test]
    public function el_tipo_feature_del_frontend_coincide_con_el_enum(): void
    {
        $tipos = (string) file_get_contents(resource_path('js/types/inertia.d.ts'));
        preg_match('/export type Feature = ([^;]+);/', $tipos, $m);
        preg_match_all("/'([a-z_]+)'/", $m[1] ?? '', $valores);

        $enum = array_map(fn (Feature $f) => $f->value, Feature::cases());

        $this->assertEqualsCanonicalizing($enum, $valores[1]);
    }
}
