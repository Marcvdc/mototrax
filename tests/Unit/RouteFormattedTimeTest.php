<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Models\Route;
use App\Http\Resources\RouteResource;
use Illuminate\Foundation\Testing\RefreshDatabase;

class RouteFormattedTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_onbekende_rijtijd_geeft_null(): void
    {
        $route = Route::factory()->create(["estimated_time" => null]);

        $this->assertNull($route->formatted_time);
        $this->assertNull((new RouteResource($route))->resolve()['formatted_time']);
    }

    public function test_bekende_rijtijd_blijft_gelijk(): void
    {
        foreach ([45 => '45 min', 60 => '1h 0min', 135 => '2h 15min'] as $minuten => $tekst) {
            $route = Route::factory()->create(['estimated_time' => $minuten]);

            $this->assertSame($tekst, $route->formatted_time, 'bij ' . $minuten . ' minuten');
        }
    }
}
