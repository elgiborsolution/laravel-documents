<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests\Feature;

use ElgiborSolution\Documents\Tests\TestCase;
use Illuminate\Support\Facades\Route;

final class RoutesTest extends TestCase
{
    public function test_template_routes_are_absent_by_default_and_every_route_is_guarded(): void
    {
        $this->assertTrue(Route::has('documents.branding.show'));
        $this->assertFalse(Route::has('documents.templates.index'), 'tenant templates are off by default');

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'documents.')) {
                $mw = $route->gatherMiddleware();
                $this->assertContains('auth:api', $mw, $route->uri());
                $this->assertNotEmpty(array_filter($mw, fn ($m) => str_starts_with($m, 'can:Documents.')), $route->uri());
            }
        }
    }
}
