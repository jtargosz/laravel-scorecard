<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Baseline\Baseline;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Engine\CheckRegistry;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\ReportBuilder;
use Jtargosz\Scorecard\Report\JsonRenderer;
use Jtargosz\Scorecard\Report\SarifRenderer;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use Jtargosz\Scorecard\Tests\Fixtures\ReportSchema;
use Jtargosz\Scorecard\Tests\Fixtures\SarifSchema;
use Jtargosz\Scorecard\Tests\TestCase;
use RuntimeException;

/**
 * Snippets and Blade messages quote lines of the scanned files, which older
 * apps may keep in another encoding than UTF-8. The files are written by the
 * test, so the repository holds no file that is not UTF-8.
 */
class EncodingTest extends TestCase
{
    /** "żółć" in Windows-1250, invalid as UTF-8. */
    private const WORD = "Za\xBF\xF3\xB3\xE6";

    protected function setUp(): void
    {
        parent::setUp();

        $root = $this->temporaryDirectory();
        mkdir($root.'/app');
        mkdir($root.'/resources/views', 0775, true);
        file_put_contents($root.'/app/Legacy.php', "<?php\n\ndd('".self::WORD."');\n");
        file_put_contents($root.'/resources/views/legacy.blade.php', "<p>{!! \$title ?? '".self::WORD."' !!}</p>\n");
        $this->app->instance(CodeIndex::class, new CodeIndex($root, ['app', 'resources/views']));
    }

    public function test_json_sarif_and_baseline_replace_invalid_bytes(): void
    {
        $report = $this->app->make(ReportBuilder::class)->build(
            Profile::Development,
            ['debug-calls-left', 'blade-unescaped-output'],
            offline: true,
        );

        $messages = [];
        foreach ($report->runs as $run) {
            foreach ($run->result->issues as $issue) {
                $messages[] = $issue->message;
            }
        }
        $this->assertContains("{!! \$title ?? '".self::WORD."' !!} prints without escaping.", $messages);

        $json = (new JsonRenderer)->render($report);
        $this->assertNull(ReportSchema::errors($json));
        $this->assertStringContainsString("\u{FFFD}", $json);

        $this->assertNull(SarifSchema::errors((new SarifRenderer)->render($report)));

        $baseline = json_decode(Baseline::encode(Baseline::fromReport($report)), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(2, $baseline['issues']);
    }

    public function test_the_command_writes_a_valid_report(): void
    {
        $this->assertSame(0, Artisan::call('scorecard', [
            '--format' => 'json',
            '--only' => 'debug-calls-left,blade-unescaped-output',
            '--offline' => true,
        ]));

        $this->assertNull(ReportSchema::errors(Artisan::output()));
    }

    public function test_a_report_that_cannot_be_written_exits_with_2(): void
    {
        $this->app->instance(FakeCheck::class, new FakeCheck('broken-title', titleThrows: new RuntimeException('no title')));
        $this->app->instance(CheckRegistry::class, new CheckRegistry($this->app, [FakeCheck::class]));

        $this->assertSame(2, Artisan::call('scorecard', ['--format' => 'json']));
        $this->assertStringContainsString('Laravel Scorecard could not write the report: RuntimeException: no title', Artisan::output());
    }
}
