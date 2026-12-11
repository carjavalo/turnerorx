<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Igual que la de Laravel, pero sin la excepción que la desactiva en pruebas.
 */
class StrictRequestForgery extends PreventRequestForgery
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
