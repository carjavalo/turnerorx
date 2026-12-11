<?php

namespace Tests\Feature\Shared;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\RequiresMysql;
use Tests\TestCase;

class DatabaseTest extends TestCase
{
    use RefreshDatabase;
    use RequiresMysql;

    #[Test]
    public function las_migraciones_crean_las_tablas_base(): void
    {
        foreach (['users', 'sessions', 'cache', 'jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Falta la tabla {$table}.");
        }
    }

    #[Test]
    public function el_servidor_usa_innodb_y_utf8mb4(): void
    {
        $this->requireMysql();

        $database = DB::connection()->getDatabaseName();
        $table = DB::selectOne(
            'select engine, table_collation from information_schema.tables where table_schema = ? and table_name = ?',
            [$database, 'users'],
        );

        $this->assertNotNull($table);
        $this->assertSame('InnoDB', $table->engine ?? $table->ENGINE);
        $this->assertStringStartsWith('utf8mb4', $table->table_collation ?? $table->TABLE_COLLATION);
    }

    #[Test]
    public function el_bloqueo_de_filas_funciona_dentro_de_una_transaccion(): void
    {
        $this->requireMysql();

        DB::table('cache')->insert(['key' => 'prueba', 'value' => '1', 'expiration' => 0]);

        $value = DB::transaction(fn () => DB::table('cache')->where('key', 'prueba')->lockForUpdate()->value('value'));

        $this->assertSame('1', $value);
    }
}
