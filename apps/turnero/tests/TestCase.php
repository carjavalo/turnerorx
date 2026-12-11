<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Las páginas Inertia cargan los assets con @vite: en pruebas no hace falta compilarlos.
        $this->withoutVite();
    }
}
