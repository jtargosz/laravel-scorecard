<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Security\SessionCookieHttpOnly;
use Jtargosz\Scorecard\Checks\Security\SessionCookieSecure;
use Jtargosz\Scorecard\Checks\Security\SessionSameSite;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SessionCookieChecksTest extends TestCase
{
    public function test_session_checks_are_skipped_without_session_routes(): void
    {
        config(['session.http_only' => false, 'session.same_site' => null, 'app.url' => 'https://example.com']);

        $this->assertSame(Status::Skipped, $this->runCheck(new SessionCookieHttpOnly)->status);
        $this->assertSame(Status::Skipped, $this->runCheck(new SessionSameSite)->status);
        $this->assertSame(Status::Skipped, $this->runCheck(new SessionCookieSecure, Profile::Production)->status);
    }

    public function test_http_only(): void
    {
        $this->addWebRoute();

        $this->assertSame(Status::Passed, $this->runCheck(new SessionCookieHttpOnly)->status);

        config(['session.http_only' => null]);
        $this->assertSame(Status::Passed, $this->runCheck(new SessionCookieHttpOnly)->status, 'Laravel defaults to true');

        config(['session.http_only' => false]);
        $result = $this->runCheck(new SessionCookieHttpOnly);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('session.http_only', $result->issues[0]->configKey);
    }

    public function test_secure_runs_only_in_production_with_https(): void
    {
        $this->addWebRoute();
        config(['session.secure' => null, 'app.url' => 'https://example.com']);

        $this->assertSame(Status::Skipped, $this->runCheck(new SessionCookieSecure)->status);
        $this->assertSame(Status::Failed, $this->runCheck(new SessionCookieSecure, Profile::Production)->status);

        config(['app.url' => 'http://localhost']);
        $result = $this->runCheck(new SessionCookieSecure, Profile::Production);
        $this->assertSame(Status::Skipped, $result->status);
        $this->assertStringContainsString('APP_URL does not use https', (string) $result->reason);

        config(['app.url' => 'https://example.com', 'session.secure' => true]);
        $this->assertSame(Status::Passed, $this->runCheck(new SessionCookieSecure, Profile::Production)->status);
    }

    /**
     * @return array<string, array{0: mixed, 1: bool, 2: Status}>
     */
    public static function sameSitePolicies(): array
    {
        return [
            'lax' => ['lax', false, Status::Passed],
            'strict uppercase' => ['Strict', false, Status::Passed],
            'none with secure' => ['none', true, Status::Passed],
            'none without secure' => ['none', false, Status::Failed],
            'not set' => [null, false, Status::Failed],
            'typo' => ['lux', false, Status::Failed],
        ];
    }

    /**
     * @dataProvider sameSitePolicies
     */
    #[DataProvider('sameSitePolicies')]
    public function test_same_site(mixed $policy, bool $secure, Status $expected): void
    {
        $this->addWebRoute();
        config(['session.same_site' => $policy, 'session.secure' => $secure]);

        $this->assertSame($expected, $this->runCheck(new SessionSameSite)->status);
    }
}
