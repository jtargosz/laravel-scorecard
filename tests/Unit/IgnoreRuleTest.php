<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Baseline\IgnoreRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IgnoreRuleTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function globs(): array
    {
        return [
            'double star, direct child' => ['app/Support/Debug/**', 'app/Support/Debug/Dumper.php', true],
            'double star, nested' => ['app/Support/Debug/**', 'app/Support/Debug/Html/Dumper.php', true],
            'double star, sibling name' => ['app/Support/Debug/**', 'app/Support/DebugBar.php', false],
            'single star stays in the directory' => ['app/*.php', 'app/Kernel.php', true],
            'single star, deeper file' => ['app/*.php', 'app/Http/Kernel.php', false],
            'leading double star, root' => ['**/legacy/*.php', 'legacy/old.php', true],
            'leading double star, nested' => ['**/legacy/*.php', 'app/legacy/old.php', true],
            'question mark' => ['app/V?.php', 'app/V2.php', true],
            'exact path with ./' => ['./composer.lock', 'composer.lock', true],
            'backslashes in the file' => ['app/Legacy/**', 'app\\Legacy\\Admin.php', true],
            'dots are literal' => ['app/a.php', 'app/aXphp', false],
        ];
    }

    /**
     * @dataProvider globs
     */
    #[DataProvider('globs')]
    public function test_glob(string $glob, string $file, bool $matches): void
    {
        $this->assertSame($matches, (new IgnoreRule('x', $glob, 'why'))->matches('x', $file));
    }

    public function test_it_matches_one_check_only(): void
    {
        $this->assertFalse((new IgnoreRule('debug-calls-left', '**', 'why'))->matches('sql-injection-raw', 'app/A.php'));
    }

    public function test_from_config(): void
    {
        [$rules, $problems] = IgnoreRule::fromConfig([
            ['check' => 'Debug-Calls-Left', 'path' => 'app/Legacy/**', 'reason' => '  old admin panel  '],
            ['check' => 'debug-calls-left', 'path' => 'app/**'],
            ['check' => 'debug-calls-left', 'reason' => 'no path'],
            'not a rule',
        ]);

        $this->assertCount(1, $rules);
        $this->assertSame('debug-calls-left', $rules[0]->check);
        $this->assertSame('old admin panel', $rules[0]->reason);
        $this->assertSame([
            "Ignore rule 2 in config/scorecard.php (debug-calls-left, app/**) has no 'reason', so it does not apply.",
            "Ignore rule 3 in config/scorecard.php needs a 'check' and a 'path', so it does not apply.",
            "Ignore rule 4 in config/scorecard.php needs a 'check' and a 'path', so it does not apply.",
        ], $problems);
    }

    public function test_empty_and_invalid_config(): void
    {
        $this->assertSame([[], []], IgnoreRule::fromConfig(null));
        $this->assertSame([[], []], IgnoreRule::fromConfig([]));
        $this->assertSame([], IgnoreRule::fromConfig('app/**')[0]);
        $this->assertCount(1, IgnoreRule::fromConfig('app/**')[1]);
    }
}
