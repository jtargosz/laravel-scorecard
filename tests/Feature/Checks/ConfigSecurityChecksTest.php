<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Security\CorsCredentialsWildcard;
use Jtargosz\Scorecard\Checks\Security\DebugModeOff;
use Jtargosz\Scorecard\Checks\Security\HashingStrength;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Tests\TestCase;

class ConfigSecurityChecksTest extends TestCase
{
    public function test_debug_mode(): void
    {
        config(['app.debug' => true]);

        $this->assertSame(Status::Skipped, $this->runCheck(new DebugModeOff)->status);

        $result = $this->runCheck(new DebugModeOff, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('app.debug', $result->issues[0]->configKey);

        config(['app.debug' => false]);
        $this->assertSame(Status::Passed, $this->runCheck(new DebugModeOff, Profile::Production)->status);
    }

    public function test_cors_with_the_default_config_passes(): void
    {
        // Laravel's default: any origin, but no credentials.
        config(['cors.allowed_origins' => ['*'], 'cors.supports_credentials' => false]);

        $this->assertSame(Status::Passed, $this->runCheck(new CorsCredentialsWildcard)->status);
    }

    public function test_cors_without_config_is_skipped(): void
    {
        config(['cors' => null]);

        $this->assertSame(Status::Skipped, $this->runCheck(new CorsCredentialsWildcard)->status);
    }

    public function test_cors_with_credentials_and_any_origin_fails(): void
    {
        config(['cors.allowed_origins' => ['*'], 'cors.supports_credentials' => true]);

        $result = $this->runCheck(new CorsCredentialsWildcard);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('cors.allowed_origins', $result->issues[0]->configKey);
    }

    public function test_cors_with_credentials_and_a_catch_all_pattern_fails(): void
    {
        config([
            'cors.allowed_origins' => ['https://app.example.com'],
            'cors.allowed_origins_patterns' => ['#^https://.*\.example\.com$#', '/.*/'],
            'cors.supports_credentials' => true,
        ]);

        $result = $this->runCheck(new CorsCredentialsWildcard);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertCount(1, $result->issues);
        $this->assertStringContainsString('/.*/', $result->issues[0]->message);
    }

    public function test_cors_with_credentials_and_exact_origins_passes(): void
    {
        config([
            'cors.allowed_origins' => ['https://app.example.com'],
            'cors.allowed_origins_patterns' => ['#^https://[a-z]+\.example\.com$#', 'not a regex ['],
            'cors.supports_credentials' => true,
        ]);

        $this->assertSame(Status::Passed, $this->runCheck(new CorsCredentialsWildcard)->status);
    }

    public function test_bcrypt_rounds(): void
    {
        config(['hashing.driver' => 'bcrypt', 'hashing.bcrypt.rounds' => 4]);

        $this->assertSame(Status::Skipped, $this->runCheck(new HashingStrength)->status, 'tests use low rounds on purpose');

        $result = $this->runCheck(new HashingStrength, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('bcrypt uses 4 rounds, at least 10 are needed.', $result->issues[0]->message);

        config(['hashing.bcrypt.rounds' => 12]);
        $this->assertSame(Status::Passed, $this->runCheck(new HashingStrength, Profile::Production)->status);

        config(['hashing.bcrypt.rounds' => null]);
        $this->assertSame(Status::Passed, $this->runCheck(new HashingStrength, Profile::Production)->status, 'Laravel default');
    }

    public function test_argon_parameters(): void
    {
        config(['hashing.driver' => 'argon2id', 'hashing.argon.memory' => 1024, 'hashing.argon.time' => 1]);

        $result = $this->runCheck(new HashingStrength, Profile::Production);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(['hashing.argon.memory', 'hashing.argon.time'], array_map(fn ($issue) => $issue->configKey, $result->issues));

        config(['hashing.argon.memory' => 65536, 'hashing.argon.time' => 4]);
        $this->assertSame(Status::Passed, $this->runCheck(new HashingStrength, Profile::Production)->status);
    }

    public function test_unknown_hashing_driver_is_skipped(): void
    {
        config(['hashing.driver' => 'custom']);

        $this->assertSame(Status::Skipped, $this->runCheck(new HashingStrength, Profile::Production)->status);
    }
}
