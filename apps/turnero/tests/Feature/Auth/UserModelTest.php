<?php

namespace Tests\Feature\Auth;

use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserModelTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function la_tabla_users_conserva_las_columnas_heredadas(): void
    {
        $this->assertTrue(Schema::hasColumns('users', [
            'nombre_completo', 'correo_electronico', 'rol', 'cedula', 'nombre_usuario', 'password',
            'session_id', 'session_start', 'last_activity', 'last_ip',
        ]));
        $this->assertFalse(Schema::hasColumn('users', 'email'));
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
    }

    #[Test]
    public function el_rol_se_lee_como_enum_y_define_los_permisos(): void
    {
        $admin = User::factory()->administrador()->create();
        $asesor = User::factory()->asesor()->create();

        $this->assertSame(Rol::Administrador, $admin->fresh()?->rol);
        $this->assertTrue($admin->esAdministrador());
        $this->assertFalse($admin->esAsesor());
        $this->assertTrue($asesor->esAsesor());
        $this->assertTrue($asesor->tieneRol(Rol::Asesor));
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'rol' => 'Administrador']);
    }

    #[Test]
    public function la_contrasena_se_guarda_cifrada_y_no_se_serializa(): void
    {
        $user = User::factory()->create(['password' => 'secreta-123', 'session_id' => null]);

        $this->assertNotSame('secreta-123', $user->getAttributes()['password']);
        $this->assertTrue(Hash::check('secreta-123', $user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
        $this->assertArrayNotHasKey('session_id', $user->toArray());
    }

    #[Test]
    public function el_nombre_de_usuario_es_unico(): void
    {
        User::factory()->create(['nombre_usuario' => 'jperez']);

        $this->expectException(QueryException::class);

        User::factory()->create(['nombre_usuario' => 'jperez']);
    }

    #[Test]
    public function el_seeder_crea_un_administrador_y_un_asesor_de_prueba(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(User::query()->where('nombre_usuario', 'admin')->firstOrFail()->esAdministrador());
        $this->assertTrue(User::query()->where('nombre_usuario', 'asesor')->firstOrFail()->esAsesor());
    }
}
