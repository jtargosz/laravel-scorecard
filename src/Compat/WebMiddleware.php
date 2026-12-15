<?php

namespace Jtargosz\Scorecard\Compat;

use Illuminate\Session\Middleware\StartSession;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Engine\Context;

/**
 * Shared logic of checks that require a middleware on routes with sessions,
 * such as CSRF protection and cookie encryption.
 */
final class WebMiddleware
{
    /**
     * Matching middleware classes, or an issue when session routes lack them.
     *
     * Apps whose session routes use the standard web group are judged by
     * that group. Apps that built their own groups are judged by their
     * session routes: the check
     * fails only when none of them runs the middleware, so routes that opt
     * out on purpose do not fail it.
     *
     * @param  list<string>  $bases
     * @return list<string>|Issue
     */
    public static function find(Context $context, array $bases, string $label): array|Issue
    {
        $middleware = $context->middleware();
        $routes = $context->routes();
        $web = $middleware->group('web');

        $webInUse = $web !== null
            && HttpMiddleware::contains($web, [StartSession::class])
            && array_filter($routes->sessionRoutes(), static fn ($route): bool => in_array('web', $route->middleware(), true)) !== [];

        if ($webInUse) {
            $found = HttpMiddleware::find($web, $bases);

            return $found !== null
                ? [$found]
                : new Issue(sprintf('The web middleware group has no %s middleware.', $label));
        }

        $sessionRoutes = $routes->sessionRoutes();
        $without = $routes->sessionRoutesWithout($bases);

        if (count($without) === count($sessionRoutes)) {
            return new Issue(sprintf(
                'None of the %d routes that use sessions has %s middleware.',
                count($sessionRoutes),
                $label
            ));
        }

        $found = [];
        foreach ($sessionRoutes as $route) {
            $class = HttpMiddleware::find($routes->middlewareFor($route), $bases);
            if ($class !== null) {
                $found[] = $class;
            }
        }

        return array_values(array_unique($found));
    }
}
