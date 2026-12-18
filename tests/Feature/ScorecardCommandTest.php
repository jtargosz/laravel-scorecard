<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Tests\Fixtures\ReportSchema;
use Jtargosz\Scorecard\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ScorecardCommandTest extends TestCase
{
    public function test_it_prints_the_header_and_scores(): void
    {
        $exitCode = Artisan::call('scorecard');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Laravel Scorecard', $output);
        $this->assertStringContainsString('Laravel '.$this->app->version(), $output);
        $this->assertStringContainsString('PHP '.PHP_VERSION, $output);
        $this->assertStringContainsString('Security', $output);
        $this->assertStringContainsString('Overall  100 / 100', $output);
        $this->assertStringContainsString('checks run only in production.', $output);
    }

    public function test_config_issues_point_at_the_env_variable(): void
    {
        config(['app.debug' => true]);

        Artisan::call('scorecard', ['--production' => true, '--only' => 'debug-mode-off']);

        $this->assertStringContainsString('env APP_DEBUG', Artisan::output());
    }

    public function test_an_empty_app_key_drops_the_score_to_49_and_shows_the_gain(): void
    {
        config(['app.key' => '']);

        Artisan::call('scorecard');
        $output = Artisan::output();

        $this->assertStringContainsString('Overall  49 / 100', $output);
        $this->assertStringContainsString('app-key-set', $output);
        $this->assertStringContainsString('(overall +51)', $output);
    }

    public function test_the_production_flag_runs_production_checks(): void
    {
        Artisan::call('scorecard', ['--production' => true]);
        $output = Artisan::output();

        $this->assertStringContainsString('profile production', $output);
        $this->assertStringContainsString('Configuration is not cached.', $output);
        $this->assertStringContainsString('Fix: Run `php artisan config:cache`', $output);
    }

    public function test_production_environments_come_from_config(): void
    {
        config(['scorecard.production_environments' => ['testing']]);

        Artisan::call('scorecard');

        $this->assertStringContainsString('profile production', Artisan::output());
    }

    public function test_disabled_checks_are_reported(): void
    {
        config(['scorecard.disabled' => ['app-key-set'], 'app.key' => '']);

        Artisan::call('scorecard');
        $output = Artisan::output();

        $this->assertStringContainsString('1 disabled', $output);
        $this->assertStringNotContainsString('APP_KEY is not set.', $output);
    }

    public function test_an_unknown_disabled_check_gets_a_note(): void
    {
        config(['scorecard.disabled' => ['debug-call-left']]);

        Artisan::call('scorecard', ['--format' => 'json', '--offline' => true]);

        $this->assertContains(
            'config/scorecard.php disables the unknown check "debug-call-left", so nothing is disabled by it.',
            json_decode(Artisan::output(), true)['notes']
        );
    }

    public function test_json_output_matches_the_schema(): void
    {
        config(['app.key' => '']);

        $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'json', '--production' => true]));
        $json = Artisan::output();

        $this->assertNull(ReportSchema::errors($json));

        $report = json_decode($json, true);
        $this->assertSame(1, $report['schemaVersion']);
        $this->assertSame(1, $report['scoreModel']);
        $this->assertSame('production', $report['profile']);
        $this->assertLessThanOrEqual(49, $report['scores']['security']);
        $this->assertLessThanOrEqual(49, $report['scores']['overall']);

        $appKey = collect($report['checks'])->firstWhere('id', 'app-key-set');
        $this->assertSame('failed', $appKey['status']);
        $this->assertSame('app.key', $appKey['issues'][0]['configKey']);
        $this->assertSame('app.key', $appKey['issues'][0]['config']['key']);
        $this->assertSame('APP_KEY', $appKey['issues'][0]['config']['env']);
        $this->assertGreaterThan(0, $appKey['impact']);
    }

    public function test_json_output_never_contains_the_app_key(): void
    {
        $key = 'base64:'.base64_encode('short-but-secret-value');
        config(['app.key' => $key]);

        Artisan::call('scorecard', ['--format' => 'json']);
        $json = Artisan::output();

        $this->assertStringNotContainsString($key, $json);
        $this->assertStringNotContainsString('short-but-secret-value', $json);
    }

    public function test_agent_format_prints_the_fix_plan(): void
    {
        config(['app.key' => '']);

        Artisan::call('scorecard', ['--format' => 'agent']);
        $output = Artisan::output();

        $this->assertStringStartsWith('# Laravel Scorecard: fix plan', $output);
        $this->assertStringContainsString('## 1. [critical] app-key-set (overall +51)', $output);
        $this->assertStringContainsString('Verify: `php artisan scorecard --only=app-key-set`', $output);
        $this->assertStringContainsString('## Rules', $output);
    }

    public function test_only_and_except_select_checks(): void
    {
        Artisan::call('scorecard', ['--format' => 'json', '--only' => 'app-key-set, writable-storage']);
        $this->assertSame(['app-key-set', 'writable-storage'], $this->checkIds(Artisan::output()));

        Artisan::call('scorecard', ['--format' => 'json']);
        $all = $this->checkIds(Artisan::output());

        Artisan::call('scorecard', ['--format' => 'json', '--except' => 'app-key-set']);
        $this->assertSame(array_values(array_diff($all, ['app-key-set'])), $this->checkIds(Artisan::output()));
    }

    public function test_unknown_check_ids_exit_with_2_and_list_valid_ids(): void
    {
        $this->assertSame(2, Artisan::call('scorecard', ['--only' => 'app-key-set,nope']));
        $output = Artisan::output();

        $this->assertStringContainsString('Unknown check id: nope.', $output);
        $this->assertStringContainsString('Valid ids: app-key-set, debug-mode-off, ', $output);
        $this->assertStringContainsString('csrf-protection', $output);
    }

    public function test_an_unknown_format_exits_with_2(): void
    {
        $this->assertSame(2, Artisan::call('scorecard', ['--format' => 'xml']));
        $this->assertStringContainsString('Use one of: console, json, agent, sarif, github, html.', Artisan::output());
    }

    public function test_fail_under_sets_the_exit_code(): void
    {
        config(['app.key' => '']);

        $this->assertSame(1, Artisan::call('scorecard', ['--fail-under' => '50']));
        $this->assertStringContainsString('Overall score 49 is below --fail-under=50.', Artisan::output());

        $this->assertSame(0, Artisan::call('scorecard', ['--fail-under' => '49']));
    }

    /**
     * @return array<int, array<int, string>>
     */
    public static function invalidThresholds(): array
    {
        return [['101'], ['-1'], ['9.5'], ['abc']];
    }

    /**
     * @dataProvider invalidThresholds
     */
    #[DataProvider('invalidThresholds')]
    public function test_an_invalid_fail_under_exits_with_2(string $value): void
    {
        $this->assertSame(2, Artisan::call('scorecard', ['--fail-under' => $value]));
    }

    public function test_output_writes_the_report_to_a_file(): void
    {
        $path = sys_get_temp_dir().'/scorecard-'.uniqid().'/report.md';

        try {
            $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'agent', '--output' => $path]));

            $this->assertStringContainsString("Report written to {$path} (overall 100).", Artisan::output());
            $this->assertStringStartsWith('# Laravel Scorecard: fix plan', (string) file_get_contents($path));
        } finally {
            @unlink($path);
            @rmdir(dirname($path));
        }
    }

    public function test_console_output_to_a_file_has_no_color_codes(): void
    {
        $path = sys_get_temp_dir().'/scorecard-'.uniqid().'.txt';

        try {
            Artisan::call('scorecard', ['--output' => $path]);
            $contents = (string) file_get_contents($path);

            $this->assertStringContainsString('Overall  100 / 100', $contents);
            $this->assertStringNotContainsString("\033[", $contents);
        } finally {
            @unlink($path);
        }
    }

    public function test_badge_is_written_next_to_any_format(): void
    {
        $dir = $this->temporaryDirectory();
        $badge = $dir.'/.github/scorecard.svg';

        $this->assertSame(0, Artisan::call('scorecard', ['--badge' => $badge]));
        $this->assertStringContainsString('[![Laravel Scorecard](', Artisan::output());
        $this->assertStringContainsString('aria-label="laravel scorecard: 100"', (string) file_get_contents($badge));

        // With JSON on stdout the message goes to stderr, which Artisan::output()
        // also captures, so the report is checked through --output.
        $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'json', '--output' => $dir.'/r.json', '--badge' => $badge]));
        $this->assertNull(ReportSchema::errors((string) file_get_contents($dir.'/r.json')));
    }

    public function test_html_format_writes_a_report_to_open_in_a_browser(): void
    {
        $file = $this->temporaryDirectory().'/scorecard.html';

        $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'html', '--output' => $file]));
        $this->assertStringContainsString('Report written to', Artisan::output());
        $html = (string) file_get_contents($file);
        $this->assertStringStartsWith("<!DOCTYPE html>\n", $html);
        $this->assertStringContainsString('<h1>Laravel Scorecard</h1>', $html);
        $this->assertStringNotContainsString(base64_encode(str_repeat('t', 32)), $html, 'never the app key');

        $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'html']));
        $this->assertStringStartsWith('<!DOCTYPE html>', Artisan::output());
    }

    public function test_badge_json_is_a_shields_endpoint(): void
    {
        $dir = $this->temporaryDirectory();
        $file = $dir.'/badge/scorecard.json';

        $this->assertSame(0, Artisan::call('scorecard', ['--badge-json' => $file]));
        $this->assertStringContainsString('https://img.shields.io/endpoint?url=', Artisan::output());
        $this->assertSame(
            ['schemaVersion' => 1, 'label' => 'laravel scorecard', 'message' => '100', 'color' => '4c1', 'cacheSeconds' => 300],
            json_decode((string) file_get_contents($file), true)
        );

        // Both badges at once, next to a report on stdout.
        $svg = $dir.'/scorecard.svg';
        config(['app.key' => '']);
        $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'json', '--badge' => $svg, '--badge-json' => $file]));
        $this->assertSame('49', json_decode((string) file_get_contents($file), true)['message']);
        $this->assertStringContainsString('laravel scorecard: 49', (string) file_get_contents($svg));
    }

    public function test_badge_json_that_cannot_be_written_exits_with_2(): void
    {
        $file = $this->temporaryDirectory().'/taken';
        mkdir($file);

        $this->assertSame(2, Artisan::call('scorecard', ['--badge-json' => $file]));
        $this->assertStringContainsString('Could not write the badge data to', Artisan::output());
    }

    public function test_sarif_and_github_formats_are_accepted(): void
    {
        $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'sarif']));
        $this->assertSame('2.1.0', json_decode(Artisan::output(), true)['version']);

        $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'github']));
        $this->assertStringStartsWith('::notice title=Laravel Scorecard::', Artisan::output());
    }

    public function test_config_is_merged(): void
    {
        $this->assertSame(['production'], config('scorecard.production_environments'));
        $this->assertSame([], config('scorecard.disabled'));
    }

    /**
     * @return list<string>
     */
    private function checkIds(string $json): array
    {
        return array_column(json_decode($json, true)['checks'], 'id');
    }
}
