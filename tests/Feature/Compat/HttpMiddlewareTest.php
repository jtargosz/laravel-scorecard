<?php

namespace Jtargosz\Scorecard\Tests\Feature\Compat;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Jtargosz\Scorecard\Compat\HttpMiddleware;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Tests\Fixtures\LegacyKernel;
use Jtargosz\Scorecard\Tests\TestCase;

class HttpMiddlewareTest extends TestCase
{
    private const CSRF = [
        'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken',
        'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken',
        'Illuminate\Foundation\Http\Middleware\PreventRequestForgery',
    ];

    public function test_it_reads_the_web_group_of_the_running_laravel_version(): void
    {
        $web = (new HttpMiddleware($this->app))->group('web');

        $this->assertNotNull($web);
        $this->assertTrue(HttpMiddleware::contains($web, [StartSession::class]));
        $this->assertTrue(HttpMiddleware::contains($web, [EncryptCookies::class]));
        $this->assertTrue(HttpMiddleware::contains($web, self::CSRF), 'CSRF middleware of Laravel '.$this->app->version());
    }

    public function test_it_reads_a_laravel_9_style_kernel(): void
    {
        $this->useLegacyKernel();
        $middleware = new HttpMiddleware($this->app);

        $this->assertSame(LegacyKernel::WEB, $middleware->group('web'));
        $this->assertSame([ThrottleRequests::class, SubstituteBindings::class], $middleware->group('api'));
        $this->assertNull($middleware->group('missing'));
    }

    public function test_it_resolves_aliases_with_parameters_and_nested_groups(): void
    {
        $this->useLegacyKernel([
            'web' => LegacyKernel::WEB,
            'account' => ['web', 'auth.session', 'throttle:60,1', fn ($request, $next) => $next($request)],
        ]);

        $this->assertSame(
            [...LegacyKernel::WEB, AuthenticateSession::class, ThrottleRequests::class],
            (new HttpMiddleware($this->app))->group('account')
        );
    }

    public function test_it_reads_groups_registered_on_the_router(): void
    {
        $this->app['router']->middlewareGroup('admin', [StartSession::class, VerifyCsrfToken::class]);

        $this->assertSame([StartSession::class, VerifyCsrfToken::class], (new HttpMiddleware($this->app))->group('admin'));
    }

    public function test_find_matches_subclasses(): void
    {
        $this->assertSame(
            'Jtargosz\Scorecard\Tests\Fixtures\WildcardCsrfMiddleware',
            HttpMiddleware::find(['Jtargosz\Scorecard\Tests\Fixtures\WildcardCsrfMiddleware'], self::CSRF)
        );
        $this->assertNull(HttpMiddleware::find(['App\Http\Middleware\DoesNotExist'], self::CSRF));
    }

    public function test_routes_with_the_web_group_use_sessions(): void
    {
        $this->addWebRoute('/form');
        $this->app['router']->middleware('api')->post('/api/items', fn () => 'ok');

        $routes = $this->routes();

        $this->assertSame(['form'], array_map(fn ($route) => $route->uri(), $routes->sessionRoutes()));
    }

    public function test_excluded_middleware_is_removed(): void
    {
        $this->addWebRoute('/webhook')->withoutMiddleware(StartSession::class);

        $this->assertFalse($this->routes()->hasSessionRoutes());
    }

    public function test_session_routes_without_a_middleware(): void
    {
        $this->addWebRoute('/form');
        $this->addWebRoute('/hook')->withoutMiddleware(self::CSRF);

        $without = $this->routes()->sessionRoutesWithout(self::CSRF);

        $this->assertSame(['hook'], array_map(fn ($route) => $route->uri(), $without));
    }

    private function routes(): Routes
    {
        return new Routes($this->app, new HttpMiddleware($this->app));
    }
}
