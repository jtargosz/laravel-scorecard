<?php

namespace Jtargosz\Scorecard\Tests\Fixtures;

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * An app/Http/Kernel.php in the Laravel 9 and 10 style.
 */
class LegacyKernel extends Kernel
{
    public const WEB = [
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        VerifyCsrfToken::class,
        SubstituteBindings::class,
    ];

    /** @var array<int, class-string|string> */
    protected $middleware = [];

    /** @var array<string, array<int, class-string|string>> */
    protected $middlewareGroups = [
        'web' => self::WEB,
        'api' => ['throttle:api', SubstituteBindings::class],
    ];

    /** Laravel 9 name of the aliases. @var array<string, class-string> */
    protected $routeMiddleware = [
        'auth.session' => AuthenticateSession::class,
        'throttle' => ThrottleRequests::class,
    ];

    /** Laravel 10+ name of the aliases. @var array<string, class-string> */
    protected $middlewareAliases = [
        'auth.session' => AuthenticateSession::class,
        'throttle' => ThrottleRequests::class,
    ];

    /**
     * @param  array<string, array<int, mixed>>  $groups
     */
    public function useGroups(array $groups): static
    {
        $this->middlewareGroups = $groups;
        $this->syncMiddlewareToRouter();

        return $this;
    }
}
