<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $configCache = implode(DIRECTORY_SEPARATOR, [
            'bootstrap',
            'cache',
            'config-test-'.getmypid().'.php',
        ]);
        $configCachePath = dirname(__DIR__).DIRECTORY_SEPARATOR.$configCache;

        if ((file_exists($configCachePath) || is_link($configCachePath)) && ! unlink($configCachePath)) {
            throw new \RuntimeException('Unable to isolate the Laravel test configuration cache.');
        }

        putenv('APP_CONFIG_CACHE='.$configCache);
        $_ENV['APP_CONFIG_CACHE'] = $configCache;
        $_SERVER['APP_CONFIG_CACHE'] = $configCache;

        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        if (
            $app['config']->get('database.default') !== 'sqlite'
            || $app['config']->get('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new \RuntimeException('Tests must use the in-memory SQLite database.');
        }

        // The tursodatabase/turso-driver-laravel package is auto-discovered and replaces
        // 'db.factory' for EVERY connection, including sqlite. That needs the libsql PHP
        // extension and does not behave like stock SQLite (single-binding queries and
        // transaction-wrapped reads were observed returning no rows). Application tests
        // therefore run on stock Laravel SQLite. Driver behavior is verified separately by
        // the bindings canary against a Turso branch (see the turso-ops skill).
        $app->singleton('db.factory', fn ($app) => new ConnectionFactory($app));
        $app->forgetInstance('db');
        Facade::clearResolvedInstance('db');
        Model::setConnectionResolver($app['db']);

        return $app;
    }
}
