<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Compat\ConfigLocation;
use Jtargosz\Scorecard\Compat\ConfigLocator;
use PHPUnit\Framework\TestCase;

class ConfigLocatorTest extends TestCase
{
    private const BASE = __DIR__.'/../Fixtures/locator';

    public function test_it_finds_the_line_and_the_env_variable(): void
    {
        $location = $this->locator()->locate('app.debug');

        $this->assertSame('config/app.php', $location->file);
        $this->assertSame(7, $location->line);
        $this->assertSame('APP_DEBUG', $location->env);
        $this->assertSame(2, $location->envExampleLine);
        $this->assertSame('config/app.php:7, env APP_DEBUG (.env.example:2)', $location->describe());
    }

    public function test_it_skips_comments_that_mention_the_key(): void
    {
        // The doc block above 'secure' also contains "'secure' =>".
        $location = $this->locator()->locate('session.secure');

        $this->assertSame(10, $location->line);
        $this->assertSame('SESSION_SECURE_COOKIE', $location->env);
        $this->assertSame(6, $location->envExampleLine, 'export VAR= lines count');
    }

    public function test_a_hard_coded_value_has_no_env_variable(): void
    {
        $location = $this->locator()->locate('session.http_only');

        $this->assertSame(12, $location->line);
        $this->assertNull($location->env);
        $this->assertSame('config/session.php:12', $location->describe());
    }

    public function test_an_env_call_split_over_two_lines_is_found(): void
    {
        $location = $this->locator()->locate('session.same_site');

        $this->assertSame(14, $location->line);
        $this->assertSame('SESSION_SAME_SITE', $location->env);
        $this->assertNull($location->envExampleLine);
    }

    public function test_nested_keys_are_found_inside_their_parent(): void
    {
        $location = $this->locator()->locate('hashing.bcrypt.rounds');

        $this->assertSame(8, $location->line);
        $this->assertSame('BCRYPT_ROUNDS', $location->env);
        $this->assertSame(7, $location->envExampleLine);
    }

    public function test_a_key_missing_from_the_published_file_falls_back_to_framework_defaults(): void
    {
        $location = $this->locator()->locate('hashing.argon.time');

        $this->assertSame('config/hashing.php', $location->file);
        $this->assertNull($location->line);
        $this->assertSame('ARGON_TIME', $location->env);
        $this->assertSame('config hashing.argon.time, env ARGON_TIME', $location->describe());
    }

    public function test_an_unpublished_file_falls_back_to_framework_defaults(): void
    {
        $location = (new ConfigLocator(self::BASE, self::BASE.'/missing-config'))->locate('app.debug');

        $this->assertNull($location->file);
        $this->assertSame('APP_DEBUG', $location->env);
        $this->assertSame('config app.debug, env APP_DEBUG (.env.example:2)', $location->describe());
    }

    public function test_unknown_keys_only_name_the_key(): void
    {
        $location = $this->locator()->locate('cors.allowed_origins');

        $this->assertEquals(new ConfigLocation('cors.allowed_origins'), $location);
        $this->assertSame('config cors.allowed_origins', $location->describe());
    }

    public function test_windows_line_endings_are_handled(): void
    {
        $base = sys_get_temp_dir().'/scorecard-locator-'.uniqid();
        mkdir($base.'/config', 0775, true);
        file_put_contents($base.'/config/app.php', "<?php\r\n\r\nreturn [\r\n    'debug' => env('APP_DEBUG'),\r\n];\r\n");
        file_put_contents($base.'/.env.example', "APP_DEBUG=true\r\n");

        try {
            $location = (new ConfigLocator($base, $base.'/config'))->locate('app.debug');

            $this->assertSame(4, $location->line);
            $this->assertSame('APP_DEBUG', $location->env);
            $this->assertSame(1, $location->envExampleLine);
        } finally {
            @unlink($base.'/config/app.php');
            @unlink($base.'/.env.example');
            @rmdir($base.'/config');
            @rmdir($base);
        }
    }

    private function locator(): ConfigLocator
    {
        return new ConfigLocator(self::BASE, self::BASE.'/config');
    }
}
