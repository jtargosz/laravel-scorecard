<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Performance\ConfigCached;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Tests\TestCase;

class ConfigCachedTest extends TestCase
{
    public function test_it_is_skipped_outside_production(): void
    {
        $this->assertSame(Status::Skipped, $this->runCheck(new ConfigCached)->status);
    }

    public function test_it_fails_in_production_without_the_cache(): void
    {
        $result = $this->runCheck(new ConfigCached, Profile::Production);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('Configuration is not cached.', $result->issues[0]->message);
    }

    public function test_it_passes_when_the_config_is_cached(): void
    {
        $cached = $this->app->getCachedConfigPath();
        $this->assertFileDoesNotExist($cached);

        // The app is already booted, so a placeholder file only affects this check.
        file_put_contents($cached, '<?php return [];');

        try {
            $this->assertSame(Status::Passed, $this->runCheck(new ConfigCached, Profile::Production)->status);
        } finally {
            @unlink($cached);
        }
    }
}
