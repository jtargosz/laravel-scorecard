<?php

namespace Jtargosz\Scorecard\Tests\Feature\Compat;

use Illuminate\Foundation\Support\Providers\EventServiceProvider;
use Jtargosz\Scorecard\Compat\EventDiscovery;
use Jtargosz\Scorecard\Tests\TestCase;
use RuntimeException;

class EventDiscoveryTest extends TestCase
{
    public function test_discovery_is_on_when_a_provider_discovers_events(): void
    {
        // Laravel 9 and the Laravel 10 skeleton return false here.
        $off = new class($this->app) extends EventServiceProvider
        {
            public function shouldDiscoverEvents(): bool
            {
                return false;
            }
        };

        // The provider that Laravel 11+ registers through withEvents().
        $on = new class($this->app) extends EventServiceProvider
        {
            public function shouldDiscoverEvents(): bool
            {
                return true;
            }
        };

        $this->assertFalse(EventDiscovery::fromProviders([])->enabled);
        $this->assertFalse(EventDiscovery::fromProviders([$off])->enabled);
        $this->assertTrue(EventDiscovery::fromProviders([$off, $on])->enabled);
    }

    public function test_a_provider_that_fails_does_not_decide(): void
    {
        $broken = new class($this->app) extends EventServiceProvider
        {
            public function shouldDiscoverEvents(): bool
            {
                throw new RuntimeException('cannot tell');
            }
        };

        $this->assertFalse(EventDiscovery::fromProviders([$broken, new \stdClass])->enabled);
    }

    public function test_it_reads_the_providers_of_the_app(): void
    {
        $this->app->register(new class($this->app) extends EventServiceProvider
        {
            public function shouldDiscoverEvents(): bool
            {
                return true;
            }

            // Nothing to scan in the test app.
            protected function discoverEventsWithin(): array
            {
                return [];
            }
        });

        $this->assertTrue(EventDiscovery::detect($this->app)->enabled);
    }
}
