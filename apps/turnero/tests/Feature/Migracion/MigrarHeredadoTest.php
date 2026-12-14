<?php

namespace Tests\Feature\Migracion;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Migración desde el sistema heredado (F5-04). La base heredada es una SQLite en memoria
 * con el esquema de UBA y datos inventados (ADR-11: nunca datos reales).
 */
class MigrarHeredadoTest extends TestCase
{
    use RefreshDatabase;

    private const CONEXION = 'heredado_prueba';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.'.self::CONEXION => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        $this->crearEsquemaHeredado();
        $this->sembrarHeredado();
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONEXION);
        parent::tearDown();
    }

    #[Test]
    public function copia_usuarios_catalogo_cajas_turnos_e_historial(): void
    {
        $this->migrar()->assertSuccessful();

        $ana = User::where('nombre_usuario', 'ana.prueba')->firstOrFail();
        $this->assertSame('Ana Prueba', $ana->nombre_completo);
        $this->assertTrue(Hash::check('clave-de-prueba', $ana->password), 'el hash heredado sirve tal cual');
        $this->assertSame(['CIT', 'CIT-A'], DB::table('user_servicio')->join('servicios', 'servicios.id', '=', 'servicio_id')->where('user_id', $ana->id)->orderBy('codigo')->pluck('codigo')->all());

        $sub = Servicio::where('codigo', 'CIT-A')->firstOrFail();
        $this->assertSame('subservicio', $sub->nivel->value);
        $this->assertSame(Servicio::where('codigo', 'CIT')->value('id'), $sub->servicio_padre_id);
        $this->assertNull(Servicio::where('nombre', 'Código raro')->value('codigo'), 'código no válido queda vacío');
        $this->assertSame(2, Caja::count());

        $turno = DB::table('turnos')->where('codigo', 'CIT')->where('numero', 1)->first();
        $this->assertNotNull($turno);
        $this->assertSame('2026-11-20', $turno->fecha_operacion);
        $this->assertSame(5, (int) $turno->prioridad, 'prioridad numérica se conserva');
        $this->assertSame('atendido', $turno->estado);
        $this->assertSame($ana->id, (int) $turno->asesor_id);
        $this->assertSame(Caja::where('numero_caja', 1)->value('id'), (int) $turno->caja_id);

        $enum = DB::table('turnos')->where('codigo', 'CIT')->where('numero', 2)->first();
        $this->assertNotNull($enum);
        $this->assertSame(3, (int) $enum->prioridad, '«normal» del esquema viejo → 3');

        $this->assertSame(1, DB::table('turno_historial')->whereJsonContains('datos_adicionales->heredado->origen', 'uba')->where('tipo_backup', 'creacion')->count());
        $sesion = DB::table('sesiones_no_presenciales')->first();
        $this->assertNotNull($sesion);
        $this->assertSame(600, (int) $sesion->duracion_segundos, 'minutos → segundos');
        $this->assertSame('Aviso de prueba', DB::table('configuracion_tv')->value('aviso_mensaje'));
    }

    #[Test]
    public function la_transferencia_heredada_se_une_al_turno_original(): void
    {
        $this->migrar()->assertSuccessful();

        $filas = DB::table('turnos')->where('codigo', 'CIT')->where('numero', 3)->get();
        $this->assertCount(1, $filas, 'un ticket es una fila (P-02)');
        $this->assertSame(Servicio::where('codigo', 'CIT-A')->value('id'), (int) $filas[0]->servicio_id);
        $this->assertSame(Servicio::where('codigo', 'CIT')->value('id'), (int) $filas[0]->servicio_origen_id);
        $this->assertSame('pendiente', $filas[0]->estado);

        $historial = DB::table('turno_historial')->where('turno_original_id', $filas[0]->id)->first();
        $this->assertNotNull($historial);
        $datos = json_decode((string) $historial->datos_adicionales, true);
        $this->assertSame(Servicio::where('codigo', 'CIT-A')->value('id'), $datos['transferencia']['hacia']);
    }

    #[Test]
    public function volver_a_correrla_no_duplica_y_actualiza_los_turnos(): void
    {
        $this->migrar()->assertSuccessful();
        $antes = $this->conteos();

        DB::connection(self::CONEXION)->table('turnos')->where('id', 2)->update(['estado' => 'atendido']);
        $this->migrar()->assertSuccessful();

        $this->assertSame($antes, $this->conteos());
        $this->assertSame('atendido', DB::table('turnos')->where('codigo', 'CIT')->where('numero', 2)->value('estado'));
        $this->assertSame('pendiente', DB::table('turnos')->where('codigo', 'CIT')->where('numero', 3)->value('estado'), 'la copia transferida sigue mandando');
    }

    #[Test]
    public function reutiliza_lo_que_ya_existe_sin_cambiarlo(): void
    {
        $propio = User::factory()->create(['nombre_usuario' => 'ana.prueba', 'nombre_completo' => 'Ana de TURNERORX']);
        Caja::factory()->create(['numero_caja' => 1, 'nombre' => 'Caja nueva']);

        $this->migrar()->assertSuccessful()->expectsOutputToContain('ya existía');

        $this->assertSame('Ana de TURNERORX', $propio->refresh()->nombre_completo);
        $this->assertSame(1, User::where('nombre_usuario', 'ana.prueba')->count());
        $this->assertSame('Caja nueva', Caja::where('numero_caja', 1)->value('nombre'));
        $this->assertSame($propio->id, (int) DB::table('turnos')->where('codigo', 'CIT')->where('numero', 1)->value('asesor_id'));
    }

    #[Test]
    public function el_ensayo_no_guarda_nada(): void
    {
        $this->migrar(['--simular' => true])->assertSuccessful()->expectsOutputToContain('Ensayo');

        $this->assertSame(0, DB::table('migracion_heredada')->count());
        $this->assertSame(0, DB::table('turnos')->count());
        $this->assertFalse(User::where('nombre_usuario', 'ana.prueba')->exists());
    }

    #[Test]
    public function rechaza_un_origen_no_valido(): void
    {
        $this->artisan('turnero:migrar-heredado', ['--origen' => 'UBA prod', '--conexion' => self::CONEXION])
            ->assertExitCode(2);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function migrar(array $extra = []): PendingCommand
    {
        $comando = $this->artisan('turnero:migrar-heredado', ['--origen' => 'uba', '--conexion' => self::CONEXION, ...$extra]);
        $this->assertInstanceOf(PendingCommand::class, $comando);

        return $comando;
    }

    /**
     * @return array<string, int>
     */
    private function conteos(): array
    {
        return collect(['users', 'servicios', 'cajas', 'user_servicio', 'turnos', 'turno_historial', 'sesiones_no_presenciales', 'migracion_heredada'])
            ->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
    }

    /** Esquema de UBA tras sus migraciones (solo las columnas que lee la migración). */
    private function crearEsquemaHeredado(): void
    {
        $esquema = Schema::connection(self::CONEXION);
        $esquema->create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('nombre_completo')->nullable();
            $t->string('correo_electronico')->nullable();
            $t->string('rol')->default('Asesor');
            $t->string('cedula')->nullable();
            $t->string('nombre_usuario')->nullable();
            $t->string('password');
            $t->timestamps();
        });
        $esquema->create('servicios', function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
            $t->string('descripcion')->nullable();
            $t->string('nivel')->default('servicio');
            $t->unsignedBigInteger('servicio_padre_id')->nullable();
            $t->string('estado')->default('activo');
            $t->string('codigo')->nullable();
            $t->integer('orden')->default(0);
            $t->boolean('ocultar_turno')->default(false);
            $t->boolean('requiere_priorizacion')->default(false);
            $t->timestamps();
        });
        $esquema->create('cajas', function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
            $t->string('descripcion')->nullable();
            $t->string('estado')->default('activa');
            $t->string('ubicacion')->nullable();
            $t->integer('numero_caja');
            $t->timestamps();
        });
        $esquema->create('user_servicio', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('servicio_id');
            $t->timestamps();
        });
        $columnasTurno = function (Blueprint $t) {
            $t->string('codigo');
            $t->integer('numero');
            $t->unsignedBigInteger('servicio_id');
            $t->unsignedBigInteger('caja_id')->nullable();
            $t->unsignedBigInteger('asesor_id')->nullable();
            $t->string('estado')->default('pendiente');
            $t->string('prioridad')->default('3');
            $t->timestamp('fecha_creacion');
            $t->timestamp('fecha_llamado')->nullable();
            $t->timestamp('fecha_atencion')->nullable();
            $t->timestamp('fecha_finalizacion')->nullable();
            $t->integer('duracion_atencion')->nullable();
            $t->text('observaciones')->nullable();
            $t->timestamps();
        };
        $esquema->create('turnos', function (Blueprint $t) use ($columnasTurno) {
            $t->id();
            $columnasTurno($t);
        });
        $esquema->create('turno_historial', function (Blueprint $t) use ($columnasTurno) {
            $t->id();
            $t->unsignedBigInteger('turno_original_id')->nullable();
            $columnasTurno($t);
            $t->timestamp('fecha_backup')->nullable();
            $t->string('tipo_backup')->default('creacion');
            $t->json('datos_adicionales')->nullable();
        });
        $esquema->create('canal_no_presencial_historial', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->text('actividad');
            $t->timestamp('inicio');
            $t->timestamp('fin')->nullable();
            $t->integer('duracion_minutos')->nullable();
            $t->timestamps();
        });
        $esquema->create('tv_configs', function (Blueprint $t) {
            $t->id();
            $t->string('ticker_message', 2000);
            $t->integer('ticker_speed')->default(35);
            $t->boolean('ticker_enabled')->default(true);
            $t->timestamps();
        });
    }

    private function sembrarHeredado(): void
    {
        $db = DB::connection(self::CONEXION);
        $db->table('users')->insert([
            ['id' => 7, 'name' => 'x', 'email' => 'x@ejemplo.test', 'nombre_completo' => 'Ana Prueba', 'correo_electronico' => 'ana@ejemplo.test',
                'rol' => 'Asesor', 'cedula' => '100', 'nombre_usuario' => 'ana.prueba', 'password' => Hash::make('clave-de-prueba')],
            ['id' => 8, 'name' => 'Admin Prueba', 'email' => 'admin@ejemplo.test', 'nombre_completo' => null, 'correo_electronico' => null,
                'rol' => 'Administrador', 'cedula' => null, 'nombre_usuario' => null, 'password' => Hash::make('otra')],
        ]);
        $db->table('servicios')->insert([
            ['id' => 20, 'nombre' => 'Cita sub', 'nivel' => 'subservicio', 'servicio_padre_id' => 10, 'codigo' => 'cit-a'],
            ['id' => 10, 'nombre' => 'Citas', 'nivel' => 'servicio', 'servicio_padre_id' => null, 'codigo' => 'CIT'],
            ['id' => 30, 'nombre' => 'Código raro', 'nivel' => 'servicio', 'servicio_padre_id' => null, 'codigo' => 'ÑÑ ÑÑ'],
        ]);
        $db->table('cajas')->insert([
            ['id' => 4, 'nombre' => 'Caja 1', 'numero_caja' => 1],
            ['id' => 5, 'nombre' => 'Caja 2', 'numero_caja' => 2],
        ]);
        $db->table('user_servicio')->insert([
            ['user_id' => 7, 'servicio_id' => 10], ['user_id' => 7, 'servicio_id' => 20],
        ]);
        $dia = '2026-11-20 ';
        $db->table('turnos')->insert([
            ['id' => 1, 'codigo' => 'CIT', 'numero' => 1, 'servicio_id' => 10, 'caja_id' => 4, 'asesor_id' => 7, 'estado' => 'atendido', 'prioridad' => '5',
                'fecha_creacion' => $dia.'08:00:00', 'fecha_llamado' => $dia.'08:05:00', 'fecha_atencion' => $dia.'08:06:00', 'fecha_finalizacion' => $dia.'08:16:00', 'duracion_atencion' => 600, 'observaciones' => null],
            ['id' => 2, 'codigo' => 'CIT', 'numero' => 2, 'servicio_id' => 10, 'caja_id' => null, 'asesor_id' => null, 'estado' => 'pendiente', 'prioridad' => 'normal',
                'fecha_creacion' => $dia.'08:01:00', 'fecha_llamado' => null, 'fecha_atencion' => null, 'fecha_finalizacion' => null, 'duracion_atencion' => null, 'observaciones' => null],
            ['id' => 3, 'codigo' => 'CIT', 'numero' => 3, 'servicio_id' => 10, 'caja_id' => 5, 'asesor_id' => 7, 'estado' => 'atendido', 'prioridad' => '3',
                'fecha_creacion' => $dia.'08:02:00', 'fecha_llamado' => $dia.'08:20:00', 'fecha_atencion' => $dia.'08:21:00', 'fecha_finalizacion' => $dia.'08:25:00', 'duracion_atencion' => 240, 'observaciones' => 'Transferido a Cita sub'],
            ['id' => 4, 'codigo' => 'CIT', 'numero' => 3, 'servicio_id' => 20, 'caja_id' => null, 'asesor_id' => null, 'estado' => 'pendiente', 'prioridad' => '3',
                'fecha_creacion' => $dia.'08:02:00', 'fecha_llamado' => null, 'fecha_atencion' => null, 'fecha_finalizacion' => null, 'duracion_atencion' => null, 'observaciones' => 'Transferido desde Citas'],
        ]);
        $db->table('turno_historial')->insert([
            'turno_original_id' => 1, 'codigo' => 'CIT', 'numero' => 1, 'servicio_id' => 10, 'estado' => 'pendiente', 'prioridad' => '5',
            'fecha_creacion' => $dia.'08:00:00', 'fecha_backup' => $dia.'08:00:00', 'tipo_backup' => 'creacion', 'datos_adicionales' => '{"ip":"0.0.0.0"}',
        ]);
        $db->table('canal_no_presencial_historial')->insert([
            'user_id' => 7, 'actividad' => 'Correo de prueba', 'inicio' => $dia.'09:00:00', 'fin' => $dia.'09:10:00', 'duracion_minutos' => 10,
        ]);
        $db->table('tv_configs')->insert(['ticker_message' => 'Aviso de prueba', 'ticker_speed' => 40, 'ticker_enabled' => true]);
    }
}
