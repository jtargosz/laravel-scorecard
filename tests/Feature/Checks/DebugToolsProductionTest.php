<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Security\DebugToolsProduction;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Tests\TestCase;

class DebugToolsProductionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require_once __DIR__.'/../../Fixtures/Stubs/debug-tools.php';
    }

    public function test_it_passes_without_debug_tools(): void
    {
        $this->assertSame(Status::Passed, $this->runCheck(new DebugToolsProduction, Profile::Production)->status);
    }

    public function test_it_runs_only_in_production(): void
    {
        $this->app->register('Laravel\Telescope\TelescopeServiceProvider');

        $this->assertSame(Status::Skipped, $this->runCheck(new DebugToolsProduction)->status);
    }

    public function test_enabled_telescope_fails(): void
    {
        $this->app->register('Laravel\Telescope\TelescopeServiceProvider');

        $result = $this->runCheck(new DebugToolsProduction, Profile::Production);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('Laravel Telescope is enabled.', $result->issues[0]->message);

        config(['telescope.enabled' => false]);
        $this->assertSame(Status::Passed, $this->runCheck(new DebugToolsProduction, Profile::Production)->status);
    }

    public function test_debugbar_follows_app_debug_unless_set(): void
    {
        $this->app->register('Barryvdh\Debugbar\ServiceProvider');

        config(['app.debug' => false, 'debugbar.enabled' => null]);
        $this->assertSame(Status::Passed, $this->runCheck(new DebugToolsProduction, Profile::Production)->status);

        config(['app.debug' => true]);
        $this->assertSame(Status::Failed, $this->runCheck(new DebugToolsProduction, Profile::Production)->status);

        config(['app.debug' => false, 'debugbar.enabled' => true]);
        $result = $this->runCheck(new DebugToolsProduction, Profile::Production);
        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('Laravel Debugbar is enabled.', $result->issues[0]->message);
    }
}
