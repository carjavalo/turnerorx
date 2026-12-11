<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Para pruebas que solo tienen sentido contra MySQL/MariaDB real (bloqueos, concurrencia; P-03).
 * Con SQLite se omiten; se ejecutan con `composer test:mysql`.
 */
trait RequiresMysql
{
    protected function requireMysql(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Requiere MySQL/MariaDB: ejecutar con composer test:mysql.');
        }
    }
}
