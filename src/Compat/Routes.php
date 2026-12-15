<?php

namespace Jtargosz\Scorecard\Compat;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Throwable;

/**
 * Registered routes and their middleware. Reads the middleware declared on
 * routes and route groups, not controller middleware, so no controller is
 * instantiated while scoring.
 */
final class Routes
{
    public const NO_SESSION_ROUTES = 'No routes use sessions.';

    /** @var list<Route>|null */
    private ?array $sessionRoutes = null;

    public function __construct(
        private Application $app,
        private HttpMiddleware $middleware,
    ) {}

    /**
     * @return list<Route>
     */
    public function all(): array
    {
        try {
            $router = $this->app->make('router');
        } catch (Throwable) {
            return [];
        }

        return $router instanceof Router ? array_values($router->getRoutes()->getRoutes()) : [];
    }

    /**
     * Middleware classes that run for a route: global, route and group
     * middleware, minus the middleware the route excludes.
     *
     * @return list<string>
     */
    public function middlewareFor(Route $route): array
    {
        $classes = $this->middleware->resolve(array_merge($this->middleware->global(), $route->middleware()));
        $excluded = $this->middleware->resolve($route->excludedMiddleware());

        if ($excluded === []) {
            return $classes;
        }

        return array_values(array_filter(
            $classes,
            static fn (string $class): bool => ! HttpMiddleware::contains([$class], $excluded)
        ));
    }

    /**
     * Routes that start a session, so they set the session cookie.
     *
     * @return list<Route>
     */
    public function sessionRoutes(): array
    {
        if ($this->sessionRoutes === null) {
            $this->sessionRoutes = array_values(array_filter(
                $this->all(),
                fn (Route $route): bool => HttpMiddleware::contains($this->middlewareFor($route), [StartSession::class])
            ));
        }

        return $this->sessionRoutes;
    }

    public function hasSessionRoutes(): bool
    {
        return $this->sessionRoutes() !== [];
    }

    /**
     * Session routes that run none of the given middleware.
     *
     * @param  list<string>  $bases
     * @return list<Route>
     */
    public function sessionRoutesWithout(array $bases): array
    {
        return array_values(array_filter(
            $this->sessionRoutes(),
            fn (Route $route): bool => ! HttpMiddleware::contains($this->middlewareFor($route), $bases)
        ));
    }
}
