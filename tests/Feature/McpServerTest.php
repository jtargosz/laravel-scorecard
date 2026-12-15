<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Reliability\DebugCallsLeft;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;
use Jtargosz\Scorecard\Mcp\ScorecardServer;
use Jtargosz\Scorecard\Mcp\Tools\ExplainCheckTool;
use Jtargosz\Scorecard\Mcp\Tools\RunCheckTool;
use Jtargosz\Scorecard\Mcp\Tools\RunScorecardTool;
use Jtargosz\Scorecard\ScorecardServiceProvider;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use Jtargosz\Scorecard\Tests\Fixtures\FakeComposerAudit;
use Jtargosz\Scorecard\Tests\TestCase;
use Laravel\Mcp\Facades\Mcp;

/**
 * Runs only where laravel/mcp is installed (Laravel 12.41+).
 */
class McpServerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists('Laravel\Mcp\Server')) {
            $this->markTestSkipped('laravel/mcp is not installed (it needs Laravel 12.41+).');
        }

        $this->app->instance(ComposerAudit::class, new FakeComposerAudit(AuditResult::of([])));
    }

    public function test_the_server_is_registered_as_a_local_server(): void
    {
        $this->assertSame(ScorecardServer::HANDLE, ScorecardServiceProvider::MCP_HANDLE);
        $this->assertNotNull(Mcp::getLocalServer(ScorecardServer::HANDLE));
    }

    public function test_run_check_returns_a_bounded_number_of_issues(): void
    {
        $issues = array_map(
            fn (int $line) => new Issue('dd() is left in the code.', 'app/Debug.php', $line, 'dd($x'.$line.');'),
            range(1, RunCheckTool::MAX_ISSUES + 1)
        );
        $this->app->instance(DebugCallsLeft::class, new FakeCheck('debug-calls-left', result: CheckResult::failed(...$issues)));

        ScorecardServer::tool(RunCheckTool::class, ['check' => 'debug-calls-left'])
            ->assertOk()
            ->assertSee(['"moreIssues":1', '"moreNewIssues":1', 'app/Debug.php'])
            ->assertDontSee('dd($x'.(RunCheckTool::MAX_ISSUES + 1).');');
    }

    public function test_run_scorecard_returns_scores_and_fixes(): void
    {
        config(['app.key' => '']);

        ScorecardServer::tool(RunScorecardTool::class, ['limit' => 3])
            ->assertOk()
            ->assertSee(['"overall":49', '"check":"app-key-set"', '"verify":"php artisan scorecard --only=app-key-set"', '"rules"']);
    }

    public function test_run_scorecard_with_the_production_profile(): void
    {
        config(['app.debug' => true]);

        ScorecardServer::tool(RunScorecardTool::class, ['production' => true, 'offline' => true])
            ->assertOk()
            ->assertSee(['"profile":"production"', '"check":"debug-mode-off"']);
    }

    public function test_run_check_confirms_one_check(): void
    {
        config(['app.key' => '']);
        ScorecardServer::tool(RunCheckTool::class, ['check' => 'app-key-set'])
            ->assertOk()
            ->assertSee(['"id":"app-key-set"', '"status":"failed"']);

        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        ScorecardServer::tool(RunCheckTool::class, ['check' => 'app-key-set'])
            ->assertOk()
            ->assertSee('"status":"passed"')
            ->assertDontSee(str_repeat('k', 32));
    }

    public function test_the_tools_survive_files_that_are_not_utf8(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/app');
        // "żółć" in Windows-1250, invalid as UTF-8.
        file_put_contents($root.'/app/Legacy.php', "<?php\n\ndd('Za\xBF\xF3\xB3\xE6');\n");
        $this->app->instance(CodeIndex::class, new CodeIndex($root, ['app']));

        ScorecardServer::tool(RunCheckTool::class, ['check' => 'debug-calls-left'])
            ->assertOk()
            ->assertSee(['"id":"debug-calls-left"', '"status":"failed"', "\u{FFFD}"]);

        ScorecardServer::tool(RunScorecardTool::class, ['offline' => true])
            ->assertOk()
            ->assertSee(['"check":"debug-calls-left"', "\u{FFFD}"]);
    }

    public function test_run_check_rejects_unknown_ids(): void
    {
        ScorecardServer::tool(RunCheckTool::class, ['check' => 'nope'])
            ->assertSee('Unknown check id "nope".');
    }

    public function test_explain_check_returns_the_docs(): void
    {
        ScorecardServer::tool(ExplainCheckTool::class, ['check' => 'env-call-outside-config'])
            ->assertOk()
            ->assertSee(['# env-call-outside-config', '## How to fix it', '## Silence it']);

        ScorecardServer::tool(ExplainCheckTool::class, ['check' => 'missing'])
            ->assertSee('Unknown check id "missing".');
    }
}
