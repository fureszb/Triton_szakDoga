<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // A RefreshDatabase minden táblát eldob, ezért csak külön tesztadatbázison futhat
        $adatbazis = $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');
        if (! str_ends_with((string) $adatbazis, '_test')) {
            throw new \RuntimeException("A tesztek csak _test végű adatbázison futhatnak, a beállított: {$adatbazis}");
        }

        return $app;
    }
}
