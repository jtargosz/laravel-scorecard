<?php

namespace Jtargosz\Scorecard\Compat;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Application as FoundationApplication;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;
use Throwable;

/**
 * Whether the app discovers its event listeners. Only then does the event
 * cache save work: without discovery Laravel reads the listeners from
 * $listen, which costs nothing. Laravel 9 and the Laravel 10 skeleton turn
 * discovery off; Laravel 11+ turns it on with withEvents() in
 * bootstrap/app.php. Tests replace it by binding an instance in the container.
 */
final class EventDiscovery
{
    public function __construct(public readonly bool $enabled) {}

    public static function detect(Application $app): self
    {
        $providers = $app instanceof FoundationApplication
            ? array_values($app->getProviders(EventServiceProvider::class))
            : [];

        return self::fromProviders($providers);
    }

    /**
     * @param  list<object>  $providers
     */
    public static function fromProviders(array $providers): self
    {
        foreach ($providers as $provider) {
            if (! $provider instanceof EventServiceProvider) {
                continue;
            }

            try {
                if ($provider->shouldDiscoverEvents() === true) {
                    return new self(true);
                }
            } catch (Throwable) {
                // A provider that cannot tell does not decide it.
            }
        }

        return new self(false);
    }
}
