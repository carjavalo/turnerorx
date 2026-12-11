<?php

namespace Tests\Feature\Shared;

use App\Http\Middleware\HandleInertiaRequests;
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
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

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
}
