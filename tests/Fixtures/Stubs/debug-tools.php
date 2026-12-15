<?php

/*
 * Empty stand-ins for the service providers of Laravel Telescope and
 * Laravel Debugbar, so tests can register them without the packages.
 */

namespace Laravel\Telescope {
    use Illuminate\Support\ServiceProvider;

    if (! class_exists(TelescopeServiceProvider::class)) {
        class TelescopeServiceProvider extends ServiceProvider {}
    }
}

namespace Barryvdh\Debugbar {
    if (! class_exists(ServiceProvider::class)) {
        class ServiceProvider extends \Illuminate\Support\ServiceProvider {}
    }
}
