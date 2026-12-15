<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use InvalidArgumentException;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use PHPUnit\Framework\TestCase;

class CheckResultTest extends TestCase
{
    public function test_equal_issues_are_kept_once(): void
    {
        $env = new Issue('env() is called outside config/.', 'app/Seeder.php', 24, "env('A') || env('B')");

        $result = CheckResult::failed(
            $env,
            new Issue('env() is called outside config/.', 'app/Seeder.php', 24, "env('A') || env('B')"),
            new Issue('env() is called outside config/.', 'app/Seeder.php', 29, "env('C')"),
        );

        $this->assertCount(2, $result->issues);
        $this->assertSame($env, $result->issues[0]);
        $this->assertSame(29, $result->issues[1]->line);
    }

    public function test_a_failed_result_needs_an_issue(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CheckResult::failed();
    }
}
