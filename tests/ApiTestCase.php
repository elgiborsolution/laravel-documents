<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    public const ALL = ['Documents.Brandings.View', 'Documents.Brandings.Edit', 'Documents.Templates.View',
        'Documents.Templates.Edit', 'Documents.Templates.Preview'];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('documents.templates.enabled', true);
        $app['config']->set('documents.branding.driver', 'database');
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Stand-in for laravel-authentication: abilities come from the user's permission list.
        Gate::before(fn ($user, string $ability) => str_starts_with($ability, 'Documents.')
            ? in_array($ability, (array) ($user->permissions ?? []), true)
            : null);
    }

    /** @param list<string> $permissions */
    protected function user(string $tenant = 'tenant-a', array $permissions = self::ALL): GenericUser
    {
        return new GenericUser(['id' => crc32($tenant), 'tenant_id' => $tenant, 'permissions' => $permissions]);
    }

    /** @param list<string> $permissions */
    protected function as(string $tenant = 'tenant-a', array $permissions = self::ALL): static
    {
        return $this->actingAs($this->user($tenant, $permissions), 'api');
    }
}
