<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Reliability\WritableStorage;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Tests\TestCase;

class WritableStorageTest extends TestCase
{
    public function test_it_passes_on_a_standard_skeleton(): void
    {
        $this->assertSame(Status::Passed, $this->runCheck(new WritableStorage)->status);
    }

    public function test_it_fails_when_the_storage_directory_is_missing(): void
    {
        $this->app->useStoragePath($this->app->basePath('missing-storage'));

        $result = $this->runCheck(new WritableStorage);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('missing-storage does not exist.', $result->issues[0]->message);
        $this->assertSame('missing-storage', $result->issues[0]->file);
    }

    public function test_it_fails_when_the_compiled_views_directory_is_missing(): void
    {
        config(['view.compiled' => $this->app->storagePath().DIRECTORY_SEPARATOR.'no-views-here']);

        $result = $this->runCheck(new WritableStorage);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringEndsWith('no-views-here does not exist.', $result->issues[0]->message);
    }
}
