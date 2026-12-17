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
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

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
