<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Tests;

use ElgiborSolution\Documents\DocumentsServiceProvider;
use ElgiborSolution\Support\SupportServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [SupportServiceProvider::class, DocumentsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        // DB_CONNECTION=pgsql|mysql runs the DB tests against a real server (CI); default is in-memory SQLite.
        $driver = env('DB_CONNECTION', 'sqlite');
        $app['config']->set('database.connections.testing', $driver === 'sqlite' ? [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ] : array_merge($app['config']->get("database.connections.{$driver}"), [
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT'),
            'database' => env('DB_DATABASE', 'testing'),
            'username' => env('DB_USERNAME'),
            'password' => env('DB_PASSWORD', ''),
        ]));
        $app['config']->set('auth.guards.api', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('auth.defaults.guard', 'api');
        $app['config']->set('documents.pdf.font_cache', sys_get_temp_dir().'/documents-test-fonts');
    }
}
