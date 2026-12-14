<?php

namespace Tests\Feature\Shared;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * F5-05: instalación limpia. Deja solo el administrador inicial y nada más.
 *
 * Sin RefreshDatabase: su transacción impide el VACUUM que hace migrate:fresh en SQLite.
 * La base de pruebas es en memoria, así que cada prueba arranca con una propia.
 */
class InstalarTurneroTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertSuccessful();
    }

    #[Test]
    public function deja_la_base_limpia_con_un_unico_administrador(): void
    {
        User::factory()->asesor()->create(['nombre_usuario' => 'viejo']);
        Servicio::factory()->create();
        Caja::factory()->create();

        $this->artisan('turnero:instalar')
            ->expectsConfirmation('¿Seguro que quiere dejar la base limpia?', 'yes')
            ->expectsOutputToContain('Base lista')
            ->assertSuccessful();

        $this->assertSame(0, Servicio::withTrashed()->count());
        $this->assertSame(0, Caja::withTrashed()->count());
        $this->assertSame(1, User::withTrashed()->count());

        $admin = User::query()->sole();
        $this->assertSame('admin', $admin->nombre_usuario);
        $this->assertSame(Rol::Administrador, $admin->rol);
        $this->assertTrue(Hash::check('Turnero2026', $admin->getAuthPassword()));

        $this->post('/login', ['nombre_usuario' => 'admin', 'password' => 'Turnero2026'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    }

    #[Test]
    public function si_no_se_confirma_no_toca_nada(): void
    {
        User::factory()->asesor()->create(['nombre_usuario' => 'viejo']);

        $this->artisan('turnero:instalar')
            ->expectsConfirmation('¿Seguro que quiere dejar la base limpia?', 'no')
            ->assertFailed();

        $this->assertDatabaseHas('users', ['nombre_usuario' => 'viejo']);
    }

    #[Test]
    public function usa_la_clave_del_env_y_rechaza_una_corta(): void
    {
        config(['turnero.instalacion.clave' => 'corta']);
        User::factory()->asesor()->create(['nombre_usuario' => 'viejo']);

        $this->artisan('turnero:instalar', ['--force' => true])->assertExitCode(2);
        $this->assertDatabaseHas('users', ['nombre_usuario' => 'viejo']);

        config(['turnero.instalacion.clave' => 'OtraClave2026']);
        $this->artisan('turnero:instalar', ['--force' => true])->assertSuccessful();

        $this->assertTrue(Hash::check('OtraClave2026', User::query()->sole()->getAuthPassword()));
    }

    #[Test]
    public function en_produccion_exige_force(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        User::factory()->asesor()->create(['nombre_usuario' => 'viejo']);

        $this->artisan('turnero:instalar')->assertExitCode(2);

        $this->assertDatabaseHas('users', ['nombre_usuario' => 'viejo']);
    }
}
