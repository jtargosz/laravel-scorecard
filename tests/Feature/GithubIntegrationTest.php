<?php

namespace Jtargosz\Scorecard\Tests\Feature;

use DateTimeImmutable;
use Illuminate\Support\Facades\Artisan;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Checks\SuppressedIssue;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Compat\ConfigLocation;
use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Report\GithubRenderer;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Report\SarifRenderer;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use Jtargosz\Scorecard\Tests\Fixtures\FakeComposerAudit;
use Jtargosz\Scorecard\Tests\Fixtures\SarifSchema;
use Jtargosz\Scorecard\Tests\TestCase;

class GithubIntegrationTest extends TestCase
{
    public function test_sarif_from_the_command_is_valid(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/app');
        file_put_contents($root.'/app/Legacy.php', "<?php\n\ndd(1);\n\$k = env('KEY');\n");
        $this->app->instance(CodeIndex::class, new CodeIndex($root, ['app']));
        $this->app->instance(ComposerAudit::class, new FakeComposerAudit(AuditResult::of([])));
        config(['app.key' => '', 'app.debug' => true]);

        $this->assertSame(0, Artisan::call('scorecard', ['--format' => 'sarif', '--production' => true]));
        $json = Artisan::output();

        $this->assertNull(SarifSchema::errors($json));

        $sarif = json_decode($json, true);
        $run = $sarif['runs'][0];
        $rules = $run['tool']['driver']['rules'];
        $ruleIds = array_column($rules, 'id');

        $this->assertSame('2.1.0', $sarif['version']);
        $this->assertContains('app-key-set', $ruleIds);
        $this->assertCount(count(array_unique($ruleIds)), $ruleIds);

        foreach ($run['results'] as $result) {
            $this->assertSame($result['ruleId'], $rules[$result['ruleIndex']]['id']);
            $this->assertCount(1, $result['locations'], 'GitHub needs exactly one location');
            $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $result['partialFingerprints'][SarifRenderer::FINGERPRINT_KEY]);
            $this->assertGreaterThanOrEqual(1, $result['locations'][0]['physicalLocation']['region']['startLine']);
        }

        foreach ($rules as $rule) {
            $this->assertLessThanOrEqual(1024, mb_strlen($rule['fullDescription']['text']));
            $this->assertStringStartsWith('https://github.com/jtargosz/laravel-scorecard/blob/main/docs/checks/', $rule['helpUri']);
        }

        $byRule = [];
        foreach ($run['results'] as $result) {
            $byRule[$result['ruleId']][] = $result;
        }

        $this->assertSame('error', $byRule['app-key-set'][0]['level']);
        $this->assertSame(
            ['uri' => 'app/Legacy.php', 'uriBaseId' => '%SRCROOT%'],
            $byRule['debug-calls-left'][0]['locations'][0]['physicalLocation']['artifactLocation']
        );
        $this->assertSame(3, $byRule['debug-calls-left'][0]['locations'][0]['physicalLocation']['region']['startLine']);

        $appKey = $rules[array_search('app-key-set', $ruleIds, true)];
        $this->assertSame('9.5', $appKey['properties']['security-severity']);
        $this->assertContains('security', $appKey['properties']['tags']);

        $debug = $rules[array_search('debug-calls-left', $ruleIds, true)];
        $this->assertArrayNotHasKey('security-severity', $debug['properties'], 'only security rules');
        $this->assertSame('warning', $debug['defaultConfiguration']['level']);
    }

    public function test_sarif_locations_for_issues_without_a_file(): void
    {
        $report = $this->report([
            new CheckRun(new FakeCheck('in-config'), CheckResult::failed(new Issue('In config.', configKey: 'app.debug'))),
            new CheckRun(new FakeCheck('in-env'), CheckResult::failed(new Issue('In env.', configKey: 'session.secure'))),
            new CheckRun(new FakeCheck('nowhere'), CheckResult::failed(new Issue('Nowhere.'))),
        ], [
            'app.debug' => new ConfigLocation('app.debug', 'config/app.php', 42, 'APP_DEBUG', 4),
            'session.secure' => new ConfigLocation('session.secure', null, null, 'SESSION_SECURE_COOKIE', 30),
        ]);

        $json = (new SarifRenderer)->render($report);
        $this->assertNull(SarifSchema::errors($json));

        $locations = array_map(
            fn ($result) => [$result['locations'][0]['physicalLocation']['artifactLocation']['uri'], $result['locations'][0]['physicalLocation']['region']['startLine']],
            json_decode($json, true)['runs'][0]['results']
        );

        $this->assertSame([['config/app.php', 42], ['.env.example', 30], ['composer.json', 1]], $locations);
        $this->assertStringContainsString(
            'Set in config/app.php:42, env APP_DEBUG (.env.example:4).',
            json_decode($json, true)['runs'][0]['results'][0]['message']['text']
        );
    }

    public function test_sarif_marks_baseline_state_and_skips_silenced_issues(): void
    {
        $run = new CheckRun(new FakeCheck('x'), CheckResult::failed(
            new Issue('Old.', 'app/A.php', 3, 'old();'),
            new Issue('New.', 'app/B.php', 5, 'new();'),
        ));
        $probe = $this->report([$run]);
        $known = [$probe->fingerprints($run)[0] => true];

        $report = $this->report([$run], [], $known, 'scorecard-baseline.json');
        $results = json_decode((new SarifRenderer)->render($report), true)['runs'][0]['results'];

        $this->assertSame(['unchanged', 'new'], array_column($results, 'baselineState'));

        // Without a baseline there is no baseline state.
        $this->assertArrayNotHasKey('baselineState', json_decode((new SarifRenderer)->render($probe), true)['runs'][0]['results'][0]);

        $old = new Issue('Old.', 'app/A.php', 3, 'old();');
        $new = new Issue('New.', 'app/B.php', 5, 'new();');
        $silenced = new CheckRun(new FakeCheck('x'), CheckResult::failed($old, $new)->withSuppressed([$new], [new SuppressedIssue($old, 'accepted')]));

        $results = json_decode((new SarifRenderer)->render($this->report([$silenced])), true)['runs'][0]['results'];
        $this->assertSame(['New.'], array_map(fn ($result) => $result['message']['text'], $results));
    }

    public function test_github_annotations(): void
    {
        $run = new CheckRun(
            new FakeCheck('sql-injection-raw', Category::Security, Severity::High),
            CheckResult::failed(
                new Issue("whereRaw() builds SQL: 100% bad,\nreally", 'app/Http/Controllers/A,B.php', 12, 'x'),
                new Issue('APP_DEBUG is on.', configKey: 'app.debug'),
            )
        );
        $low = new CheckRun(new FakeCheck('log-level', Category::Performance, Severity::Low), CheckResult::failed(new Issue('Debug level.')));

        $output = (new GithubRenderer)->render($this->report(
            [$run, $low],
            ['app.debug' => new ConfigLocation('app.debug', 'config/app.php', 42, 'APP_DEBUG', 4)]
        ));
        $lines = explode("\n", trim($output));

        // The summary comes first, so GitHub's limit of 10 notices per step never hides it.
        $this->assertStringStartsWith('::notice title=Laravel Scorecard::security ', $lines[0]);
        $this->assertStringNotContainsString('not shown', $lines[0]);
        $this->assertSame(
            '::error file=app/Http/Controllers/A%2CB.php,line=12,title=sql-injection-raw (high)::whereRaw() builds SQL: 100%25 bad,%0Areally%0AFix: Fix sql-injection-raw.',
            $lines[1]
        );
        $this->assertSame('::error file=config/app.php,line=42,title=sql-injection-raw (high)::APP_DEBUG is on.%0AFix: Fix sql-injection-raw.', $lines[2]);
        $this->assertSame('::notice title=log-level (low)::Debug level.%0AFix: Fix log-level.', $lines[3]);
    }

    public function test_github_summary_counts_issues_beyond_the_annotation_limit(): void
    {
        $issues = array_map(fn (int $line) => new Issue('Raw SQL.', 'app/Report.php', $line, 'x'.$line), range(1, 12));
        $errors = new CheckRun(new FakeCheck('sql-injection-raw', Category::Security, Severity::High), CheckResult::failed(...$issues));
        $notices = new CheckRun(
            new FakeCheck('log-level', Category::Performance, Severity::Low),
            CheckResult::failed(...array_map(fn (int $n) => new Issue('Debug level '.$n.'.'), range(1, 10)))
        );

        $lines = explode("\n", trim((new GithubRenderer)->render($this->report([$errors, $notices]))));

        // 2 of the 12 errors, and 1 of the 10 notices, because the summary is a notice too.
        $this->assertStringContainsString('3 issues not shown as annotations', $lines[0]);
        $this->assertCount(1 + 12 + 10, $lines);
    }

    public function test_github_annotations_skip_baselined_issues(): void
    {
        $run = new CheckRun(new FakeCheck('x'), CheckResult::failed(new Issue('Old.', 'app/A.php', 3, 'old();'), new Issue('New.', 'app/B.php', 5, 'new();')));
        $known = [$this->report([$run])->fingerprints($run)[0] => true];

        $output = (new GithubRenderer)->render($this->report([$run], [], $known, 'scorecard-baseline.json'));

        $this->assertStringNotContainsString('Old.', $output);
        $this->assertStringContainsString('New.', $output);
        $this->assertStringContainsString('1 known issues in scorecard-baseline.json', $output);
    }

    public function test_suggestions_open_no_alerts_or_annotations(): void
    {
        $report = $this->report([
            new CheckRun(new FakeCheck('lazy', Category::Performance, Severity::Suggestion), CheckResult::failed(new Issue('Optional.'))),
        ]);

        $this->assertSame([], json_decode((new SarifRenderer)->render($report), true)['runs'][0]['results']);
        $this->assertStringNotContainsString('Optional.', (new GithubRenderer)->render($report));
    }

    public function test_github_property_escaping(): void
    {
        $this->assertSame('a%3Ab%2Cc%25d%0Ae', GithubRenderer::property("a:b,c%d\ne"));
        $this->assertSame('a:b,c%25d%0D%0Ae', GithubRenderer::data("a:b,c%d\r\ne"));
    }

    /**
     * @param  list<CheckRun>  $runs
     * @param  array<string, ConfigLocation>  $locations
     * @param  array<string, true>  $baselined
     */
    private function report(array $runs, array $locations = [], array $baselined = [], ?string $baselineFile = null): Report
    {
        return new Report(
            '0.1.0', '13.0.0', '8.4.0', 'local', Profile::Development, $runs,
            (new ScoreCalculator)->calculate($runs), [], [], new DateTimeImmutable('2026-12-01'),
            $locations, $baselined, $baselineFile
        );
    }
}
