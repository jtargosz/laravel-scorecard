<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Checks\Reliability\DebugCallsLeft;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Engine\Context;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use Jtargosz\Scorecard\Tests\Fixtures\ReportSchema;
use Jtargosz\Scorecard\Tests\TestCase;

class IgnoreRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $root = $this->temporaryDirectory();
        mkdir($root.'/app/Legacy', 0775, true);
        file_put_contents($root.'/app/Legacy/Admin.php', "<?php\n\ndd(1);\n");
        file_put_contents($root.'/app/Checkout.php', "<?php\n\ndd(2);\n");

        $this->app->instance(CodeIndex::class, new CodeIndex($root, ['app']));
    }

    public function test_a_rule_silences_matching_files_only(): void
    {
        config(['scorecard.ignore' => [
            ['check' => 'debug-calls-left', 'path' => 'app/Legacy/**', 'reason' => 'old admin panel, removed in Q1'],
        ]]);

        $result = $this->runCheck(new DebugCallsLeft);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(['app/Checkout.php'], array_map(fn ($issue) => $issue->file, $result->issues));
        $this->assertSame('old admin panel, removed in Q1', $result->suppressed[0]->reason);
        $this->assertSame('config', $result->suppressed[0]->source);
    }

    public function test_a_check_with_every_issue_ignored_passes(): void
    {
        config(['scorecard.ignore' => [['check' => 'debug-calls-left', 'path' => 'app/**', 'reason' => 'debug app']]]);

        $this->assertSame(Status::Passed, $this->runCheck(new DebugCallsLeft)->status);
    }

    public function test_a_rule_without_a_reason_does_not_apply_and_leaves_a_note(): void
    {
        config(['scorecard.ignore' => [['check' => 'debug-calls-left', 'path' => 'app/**']]]);

        $context = $this->context();
        $result = (new Runner)->run([new DebugCallsLeft], $context)[0]->result;

        $this->assertCount(2, $result->issues);
        $this->assertSame(
            ["Ignore rule 1 in config/scorecard.php (debug-calls-left, app/**) has no 'reason', so it does not apply."],
            $context->notes()
        );
    }

    public function test_the_report_shows_the_source_and_unknown_checks(): void
    {
        config(['scorecard.ignore' => [
            ['check' => 'debug-calls-left', 'path' => 'app/Legacy/**', 'reason' => 'old admin panel'],
            ['check' => 'no-such-check', 'path' => 'app/**', 'reason' => 'typo'],
        ]]);

        Artisan::call('scorecard', ['--only' => 'debug-calls-left']);
        $output = Artisan::output();

        $this->assertStringContainsString('old admin panel (config/scorecard.php)', $output);
        $this->assertStringContainsString('An ignore rule in config/scorecard.php names the unknown check "no-such-check".', $output);

        Artisan::call('scorecard', ['--only' => 'debug-calls-left', '--format' => 'json']);
        $json = Artisan::output();

        $this->assertNull(ReportSchema::errors($json));
        $this->assertSame('config', json_decode($json, true)['checks'][0]['suppressed'][0]['source']);
    }

    public function test_ci_skips_checks_that_need_a_database(): void
    {
        $check = new FakeCheck('db', database: true);

        $runs = (new Runner)->run([$check], new Context($this->app, Profile::Development, ['ci' => true]));

        $this->assertSame(Status::Skipped, $runs[0]->result->status);
        $this->assertSame(Runner::CI_NO_DATABASE, $runs[0]->result->reason);

        // Without --ci the check runs when the database answers. Older
        // Testbench versions default to MySQL, which the test run lacks.
        config(['database.default' => 'scorecard', 'database.connections.scorecard' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->assertSame(Status::Passed, $this->runCheck($check)->status);
    }

    public function test_ci_option_skips_pending_migrations(): void
    {
        Artisan::call('scorecard', ['--ci' => true, '--only' => 'pending-migrations', '--format' => 'json']);

        $this->assertSame(Runner::CI_NO_DATABASE, json_decode(Artisan::output(), true)['checks'][0]['reason']);
    }
}
