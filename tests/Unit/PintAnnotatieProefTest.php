<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Models\Route;

class PintAnnotatieProefTest extends TestCase
{
    public function test_proef(): void
    {
        $naam = "route";

        $this->assertSame('route: ' . Route::class, $naam . ': ' . Route::class);
    }
}
