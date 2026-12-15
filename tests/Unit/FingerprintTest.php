<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Baseline\Fingerprint;
use Jtargosz\Scorecard\Checks\Issue;
use PHPUnit\Framework\TestCase;

class FingerprintTest extends TestCase
{
    public function test_moving_code_to_another_line_keeps_the_fingerprint(): void
    {
        $before = Fingerprint::forIssues('debug-calls-left', [new Issue('dd() left in code.', 'app/Foo.php', 10, 'dd($user);')]);
        $after = Fingerprint::forIssues('debug-calls-left', [new Issue('dd() left in code.', 'app/Foo.php', 42, 'dd($user);')]);

        $this->assertSame($before, $after);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $before[0]);
    }

    public function test_line_endings_whitespace_and_separators_do_not_matter(): void
    {
        $unix = Fingerprint::forIssues('x', [new Issue('m', 'app/Http/Foo.php', 1, "foo(\n    \$a\n);")]);
        $windows = Fingerprint::forIssues('x', [new Issue('m', 'app\\Http\\Foo.php', 1, "foo(\r\n  \$a\r\n);")]);

        $this->assertSame($unix, $windows);
    }

    public function test_identical_issues_in_one_file_get_different_fingerprints(): void
    {
        $fingerprints = Fingerprint::forIssues('x', [
            new Issue('m', 'app/Foo.php', 1, 'dd($a);'),
            new Issue('m', 'app/Foo.php', 9, 'dd($a);'),
        ]);

        $this->assertNotSame($fingerprints[0], $fingerprints[1]);
    }

    public function test_config_issues_are_keyed_by_check_and_config_key(): void
    {
        $a = Fingerprint::forIssues('app-key-set', [new Issue('APP_KEY is not set.', configKey: 'app.key')]);
        $b = Fingerprint::forIssues('app-key-set', [new Issue('Different wording.', configKey: 'app.key')]);
        $c = Fingerprint::forIssues('other-check', [new Issue('APP_KEY is not set.', configKey: 'app.key')]);

        $this->assertSame($a, $b);
        $this->assertNotSame($a, $c);
    }
}
