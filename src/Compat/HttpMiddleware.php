<?php

namespace Jtargosz\Scorecard\Compat;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use ReflectionProperty;
use Throwable;

/**
 * Reads the HTTP middleware stack of the booted app on Laravel 9 to 13.
 *
 * Laravel 9 and 10 declare it in app/Http/Kernel.php. Laravel 11+ declares
 * it in bootstrap/app.php with withMiddleware(), which is applied to the
 * kernel when the kernel is resolved. Resolving the kernel first and then
 * reading it covers both styles. Groups and aliases registered on the
 * router directly (Route::middlewareGroup) are read from the router.
 */
final class HttpMiddleware
{
    private const MAX_DEPTH = 10;

    /** @var array<string, array<int, mixed>>|null */
    private ?array $groups = null;

    /** @var array<string, string>|null */
    private ?array $aliases = null;

    /** @var list<string>|null */
    private ?array $global = null;

    private bool $kernelResolved = false;

    private ?object $kernel = null;

    public function __construct(private Application $app, ?object $kernel = null)
    {
        if ($kernel !== null) {
            $this->kernel = $kernel;
            $this->kernelResolved = true;
        }
    }

    /**
     * Raw group definitions, as written by the app.
     *
     * @return array<string, array<int, mixed>>
     */
    public function groups(): array
    {
        if ($this->groups !== null) {
            return $this->groups;
        }

        // Resolve the kernel first: on Laravel 11+ that is when the groups are set.
        $kernel = $this->kernel();
        $groups = $this->router()?->getMiddlewareGroups() ?? [];

        if ($kernel !== null) {
            $fromKernel = method_exists($kernel, 'getMiddlewareGroups')
                ? $kernel->getMiddlewareGroups()
                : $this->property($kernel, 'middlewareGroups');

            $groups = array_merge($groups, is_array($fromKernel) ? $fromKernel : []);
        }

        return $this->groups = $groups;
    }

    /**
     * @return array<string, string> alias => class
     */
    public function aliases(): array
    {
        if ($this->aliases !== null) {
            return $this->aliases;
        }

        $kernel = $this->kernel();
        $aliases = $this->router()?->getMiddleware() ?? [];

        if ($kernel !== null) {
            // Laravel 9 calls them route middleware, Laravel 10+ aliases.
            foreach (['routeMiddleware', 'middlewareAliases'] as $property) {
                $aliases = array_merge($aliases, $this->property($kernel, $property));
            }

            foreach (['getRouteMiddleware', 'getMiddlewareAliases'] as $method) {
                if (method_exists($kernel, $method)) {
                    $value = $kernel->{$method}();
                    $aliases = array_merge($aliases, is_array($value) ? $value : []);
                }
            }
        }

        return $this->aliases = array_filter($aliases, 'is_string');
    }

    /**
     * Global middleware classes, run on every request.
     *
     * @return list<string>
     */
    public function global(): array
    {
        if ($this->global !== null) {
            return $this->global;
        }

        $kernel = $this->kernel();

        if ($kernel === null) {
            return $this->global = [];
        }

        $entries = method_exists($kernel, 'getGlobalMiddleware')
            ? $kernel->getGlobalMiddleware()
            : $this->property($kernel, 'middleware');

        return $this->global = $this->resolve(is_array($entries) ? $entries : []);
    }

    /**
     * Middleware classes of a group, or null when the app has no such group.
     *
     * @return list<string>|null
     */
    public function group(string $name): ?array
    {
        $groups = $this->groups();

        return isset($groups[$name]) ? $this->resolve($groups[$name]) : null;
    }

    /**
     * Turns middleware entries (classes, aliases with parameters, groups)
     * into class names. Closures are skipped.
     *
     * @param  array<int, mixed>  $entries
     * @return list<string>
     */
    public function resolve(array $entries, int $depth = 0): array
    {
        $groups = $this->groups();
        $aliases = $this->aliases();
        $classes = [];

        foreach ($entries as $entry) {
            if (! is_string($entry) || $entry === '') {
                continue;
            }

            $name = explode(':', $entry, 2)[0];

            if (isset($groups[$name]) && $depth < self::MAX_DEPTH) {
                array_push($classes, ...$this->resolve($groups[$name], $depth + 1));

                continue;
            }

            $classes[] = ltrim($aliases[$name] ?? $name, '\\');
        }

        return array_values(array_unique($classes));
    }

    /**
     * First class in $classes that is one of $bases or extends one of them.
     *
     * @param  list<string>  $classes
     * @param  list<string>  $bases
     */
    public static function find(array $classes, array $bases): ?string
    {
        foreach ($classes as $class) {
            foreach ($bases as $base) {
                if (strcasecmp($class, $base) === 0) {
                    return $class;
                }

                try {
                    if (class_exists($class) && is_a($class, $base, true)) {
                        return $class;
                    }
                } catch (Throwable) {
                    // A middleware class that fails to autoload cannot match.
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $classes
     * @param  list<string>  $bases
     */
    public static function contains(array $classes, array $bases): bool
    {
        return self::find($classes, $bases) !== null;
    }

    private function kernel(): ?object
    {
        if (! $this->kernelResolved) {
            $this->kernelResolved = true;

            try {
                $this->kernel = $this->app->bound(HttpKernel::class) ? $this->app->make(HttpKernel::class) : null;
            } catch (Throwable) {
                $this->kernel = null;
            }
        }

        return $this->kernel;
    }

    private function router(): ?Router
    {
        try {
            $router = $this->app->make('router');
        } catch (Throwable) {
            return null;
        }

        return $router instanceof Router ? $router : null;
    }

    /**
     * @return array<mixed>
     */
    private function property(object $object, string $name): array
    {
        if (! property_exists($object, $name)) {
            return [];
        }

        $value = (new ReflectionProperty($object, $name))->getValue($object);

        return is_array($value) ? $value : [];
    }
}
