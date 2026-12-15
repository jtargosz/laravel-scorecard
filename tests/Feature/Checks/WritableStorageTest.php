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

    public function test_it_requires_the_views_directory_when_the_compiled_path_could_not_be_resolved(): void
    {
        // config/view.php uses realpath(storage_path('framework/views')), which
        // is false when the directory is missing, and Blade then fails on every view.
        $this->app->useStoragePath($this->temporaryDirectory());
        config(['view.compiled' => false]);

        $result = $this->runCheck(new WritableStorage);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertCount(1, $result->issues);
        $this->assertStringEndsWith('framework/views does not exist.', $result->issues[0]->message);
    }

    public function test_it_fails_when_a_cached_config_has_no_compiled_path_although_the_directory_exists(): void
    {
        // config:cache ran before storage/framework/views existed, for example
        // in a Docker build, and the directory was created later.
        $storage = $this->temporaryDirectory();
        mkdir($storage.'/framework/views', 0775, true);
        $this->app->useStoragePath($storage);
        config(['view.compiled' => false]);

        $result = $this->runCheck(new WritableStorage);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertCount(1, $result->issues);
        $this->assertSame('The compiled view path (view.compiled) is empty, so Blade cannot compile any view.', $result->issues[0]->message);
        $this->assertSame('view.compiled', $result->issues[0]->configKey);
    }

    public function test_file_sessions_need_their_directory_when_routes_use_sessions(): void
    {
        $storage = $this->temporaryDirectory();
        mkdir($storage.'/framework/views', 0775, true);
        $this->app->useStoragePath($storage);
        config([
            'view.compiled' => $storage.'/framework/views',
            'session.driver' => 'file',
            // Not a path: the check falls back to storage/framework/sessions.
            'session.files' => null,
        ]);

        $this->assertSame(Status::Passed, $this->runCheck(new WritableStorage)->status, 'no route uses sessions');

        $this->addWebRoute();
        $result = $this->runCheck(new WritableStorage);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertCount(1, $result->issues);
        $this->assertStringEndsWith('framework/sessions does not exist.', $result->issues[0]->message);

        config(['session.driver' => 'database']);
        $this->assertSame(Status::Passed, $this->runCheck(new WritableStorage)->status, 'database sessions');
    }
}
