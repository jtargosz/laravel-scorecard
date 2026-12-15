<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use Jtargosz\Scorecard\Tests\TestCase;
use RuntimeException;

class RunnerTest extends TestCase
{
    public function test_disabled_checks_do_not_run(): void
    {
        $runs = (new Runner)->run(
            [new FakeCheck('off', throws: new RuntimeException('should not run'))],
            $this->context(),
            ['off']
        );

        $this->assertSame(Status::Disabled, $runs[0]->result->status);
    }

    public function test_production_only_checks_are_skipped_outside_production(): void
    {
        $check = new FakeCheck('prod', onlyInProduction: true);

        $this->assertSame(Status::Skipped, $this->runCheck($check)->status);
        $this->assertSame(Runner::PRODUCTION_ONLY, $this->runCheck($check)->reason);
        $this->assertSame(Status::Passed, $this->runCheck($check, Profile::Production)->status);
    }

    public function test_network_checks_are_skipped_offline(): void
    {
        $check = new FakeCheck('net', network: true, throws: new RuntimeException('should not call out'));

        $runs = (new Runner)->run([$check], new Context($this->app, Profile::Development, ['offline' => true]));

        $this->assertSame(Status::Skipped, $runs[0]->result->status);
        $this->assertSame(Runner::OFFLINE, $runs[0]->result->reason);
    }

    public function test_a_crashing_check_becomes_an_error_and_the_rest_still_run(): void
    {
        $runs = (new Runner)->run([
            new FakeCheck('broken', throws: new RuntimeException('boom')),
            new FakeCheck('fine'),
        ], $this->context());

        $this->assertSame(Status::Error, $runs[0]->result->status);
        $this->assertSame('RuntimeException: boom', $runs[0]->result->reason);
        $this->assertSame(Status::Passed, $runs[1]->result->status);
    }
}
