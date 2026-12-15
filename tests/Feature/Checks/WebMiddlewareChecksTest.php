<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Jtargosz\Scorecard\Checks\Security\CookieEncryption;
use Jtargosz\Scorecard\Checks\Security\CsrfProtection;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Tests\Fixtures\LegacyKernel;
use Jtargosz\Scorecard\Tests\Fixtures\WildcardCsrfMiddleware;
use Jtargosz\Scorecard\Tests\TestCase;
use ReflectionProperty;

class WebMiddlewareChecksTest extends TestCase
{
    public function test_both_are_skipped_without_session_routes(): void
    {
        $this->app['router']->middleware('api')->post('/api/items', fn () => 'ok');

        foreach ([new CsrfProtection, new CookieEncryption] as $check) {
            $result = $this->runCheck($check);

            $this->assertSame(Status::Skipped, $result->status, $check->id());
            $this->assertSame(Routes::NO_SESSION_ROUTES, $result->reason);
        }
    }

    public function test_both_pass_with_the_default_web_group(): void
    {
        $this->addWebRoute();

        $this->assertSame(Status::Passed, $this->runCheck(new CsrfProtection)->status);
        $this->assertSame(Status::Passed, $this->runCheck(new CookieEncryption)->status);
    }

    public function test_both_pass_with_a_laravel_9_style_kernel(): void
    {
        $this->useLegacyKernel();
        $this->addWebRoute();

        $this->assertSame(Status::Passed, $this->runCheck(new CsrfProtection)->status);
        $this->assertSame(Status::Passed, $this->runCheck(new CookieEncryption)->status);
    }

    public function test_csrf_fails_when_the_web_group_has_no_csrf_middleware(): void
    {
        $this->useLegacyKernel(['web' => $this->webWithout(VerifyCsrfToken::class)]);
        $this->addWebRoute();

        $result = $this->runCheck(new CsrfProtection);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('The web middleware group has no CSRF middleware.', $result->issues[0]->message);
    }

    public function test_cookie_encryption_fails_when_the_web_group_has_no_encrypt_cookies(): void
    {
        $this->useLegacyKernel(['web' => $this->webWithout(EncryptCookies::class)]);
        $this->addWebRoute();

        $result = $this->runCheck(new CookieEncryption);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('The web middleware group has no EncryptCookies middleware.', $result->issues[0]->message);
    }

    public function test_csrf_fails_when_it_excludes_every_url(): void
    {
        $this->useLegacyKernel(['web' => [StartSession::class, EncryptCookies::class, WildcardCsrfMiddleware::class]]);
        $this->addWebRoute();

        $result = $this->runCheck(new CsrfProtection);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringContainsString('excludes every URL', $result->issues[0]->message);
    }

    public function test_csrf_fails_when_validate_csrf_tokens_excepts_everything(): void
    {
        $class = 'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken';

        if (! property_exists($class, 'neverVerify')) {
            $this->markTestSkipped('validateCsrfTokens(except: ...) exists on Laravel 11+.');
        }

        $class::except(['*']);

        try {
            $this->addWebRoute();
            $this->assertSame(Status::Failed, $this->runCheck(new CsrfProtection)->status);
        } finally {
            (new ReflectionProperty($class, 'neverVerify'))->setValue(null, []);
        }
    }

    public function test_one_excluded_route_does_not_fail_custom_groups(): void
    {
        // No standard web group: judged by session routes.
        $session = [StartSession::class, EncryptCookies::class, VerifyCsrfToken::class];
        $this->useLegacyKernel(['site' => $session]);

        $this->app['router']->middleware('site')->post('/form', fn () => 'ok');
        $this->app['router']->middleware('site')->post('/hook', fn () => 'ok')->withoutMiddleware(VerifyCsrfToken::class);

        $this->assertSame(Status::Passed, $this->runCheck(new CsrfProtection)->status);
    }

    public function test_custom_groups_fail_when_no_session_route_has_csrf(): void
    {
        $this->useLegacyKernel(['site' => [StartSession::class, EncryptCookies::class]]);
        $this->app['router']->middleware('site')->post('/form', fn () => 'ok');

        $result = $this->runCheck(new CsrfProtection);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('None of the 1 routes that use sessions has CSRF middleware.', $result->issues[0]->message);
    }

    /**
     * @return list<string>
     */
    private function webWithout(string $class): array
    {
        return array_values(array_filter(LegacyKernel::WEB, static fn (string $middleware): bool => $middleware !== $class));
    }
}
