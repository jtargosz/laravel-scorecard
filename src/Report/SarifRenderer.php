<?php

namespace Jtargosz\Scorecard\Report;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Scorecard;

/**
 * SARIF 2.1.0 for GitHub Code Scanning and other SARIF viewers.
 *
 * GitHub needs a location on every result. Issues without a file use the
 * config file or .env.example line that sets the value, and as a last
 * resort composer.json, the one file every project has. Silenced issues
 * are left out, so they never open alerts.
 */
final class SarifRenderer
{
    public const SCHEMA = 'https://json.schemastore.org/sarif-2.1.0.json';

    public const FINGERPRINT_KEY = 'laravelScorecard/v1';

    /** GitHub: 9.0+ critical, 7.0-8.9 high, 4.0-6.9 medium, 0.1-3.9 low. */
    private const SECURITY_SEVERITY = [
        'critical' => '9.5',
        'high' => '8.0',
        'medium' => '5.5',
        'low' => '2.0',
    ];

    /** GitHub limits these texts to 1024 characters. */
    private const MAX_DESCRIPTION = 1024;

    private const FALLBACK_FILE = 'composer.json';

    public function render(Report $report): string
    {
        return json_encode($this->toArray($report), JsonRenderer::JSON_FLAGS | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Report $report): array
    {
        $rules = [];
        $ruleIndex = [];

        foreach ($report->runs as $run) {
            $id = $run->check->id();

            if (! isset($ruleIndex[$id])) {
                $ruleIndex[$id] = count($rules);
                $rules[] = $this->rule($run->check, $report->verifyCommand($run->check));
            }
        }

        $results = [];

        // Suggestions are optional and never scored, so they open no alerts.
        foreach ($report->fixOrder() as $run) {
            $fingerprints = $report->fingerprints($run);

            foreach ($run->result->issues as $index => $issue) {
                $results[] = $this->result($report, $run, $issue, $fingerprints[$index], $ruleIndex[$run->check->id()], $index);
            }
        }

        $driver = ['name' => 'Laravel Scorecard', 'informationUri' => Scorecard::REPOSITORY_URL];

        // Code Scanning prefers semanticVersion; dev builds only have a version.
        if (preg_match('/^v?(\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?)$/', $report->toolVersion, $match) === 1) {
            $driver['semanticVersion'] = $match[1];
        } else {
            $driver['version'] = $report->toolVersion;
        }

        $driver['rules'] = $rules;

        $scores = [];
        foreach (Category::cases() as $category) {
            $scores[$category->value] = $report->scores->category($category);
        }
        $scores['overall'] = $report->scores->overall;

        return [
            '$schema' => self::SCHEMA,
            'version' => '2.1.0',
            'runs' => [[
                'tool' => ['driver' => $driver],
                'results' => $results,
                'properties' => [
                    'profile' => $report->profile->value,
                    'laravel' => $report->laravelVersion,
                    'php' => $report->phpVersion,
                    'scores' => $scores,
                ],
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(Check $check, string $verify): array
    {
        $severity = $check->severity();
        $tags = array_values(array_unique([$check->category()->value, 'laravel']));

        $properties = [
            'tags' => $tags,
            'precision' => $check->precision(),
            'problem.severity' => match ($severity) {
                Severity::Critical, Severity::High => 'error',
                Severity::Medium => 'warning',
                Severity::Low, Severity::Suggestion => 'recommendation',
            },
        ];

        // Only security rules get a security severity; with it GitHub lists
        // the alerts under security and sorts them by it.
        if ($check->category() === Category::Security && isset(self::SECURITY_SEVERITY[$severity->value])) {
            $properties['security-severity'] = self::SECURITY_SEVERITY[$severity->value];
        }

        return [
            'id' => $check->id(),
            'name' => str_replace(' ', '', ucwords(str_replace('-', ' ', $check->id()))),
            'shortDescription' => ['text' => self::limit($check->title())],
            'fullDescription' => ['text' => self::limit($check->why())],
            'help' => [
                'text' => $this->helpText($check, $verify),
                'markdown' => $this->helpMarkdown($check, $verify),
            ],
            'helpUri' => Scorecard::docsUrl($check->id()),
            'defaultConfiguration' => ['level' => self::level($severity)],
            'properties' => $properties,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Report $report, CheckRun $run, Issue $issue, string $fingerprint, int $ruleIndex, int $index): array
    {
        $message = $issue->message;

        if ($issue->file === null && ($config = $report->configLocation($issue)) !== null) {
            $message .= ' Set in '.$config->describe().'.';
        }

        $location = $report->sourceLocation($issue) ?? ['file' => self::FALLBACK_FILE, 'line' => 1];

        $result = [
            'ruleId' => $run->check->id(),
            'ruleIndex' => $ruleIndex,
            'level' => self::level($run->check->severity()),
            'message' => ['text' => $message],
            'locations' => [[
                'physicalLocation' => array_merge(
                    ['artifactLocation' => self::artifact($location['file'])],
                    ['region' => ['startLine' => max(1, $location['line'] ?? 1)]]
                ),
            ]],
            'partialFingerprints' => [self::FINGERPRINT_KEY => $fingerprint],
        ];

        if ($report->baselineFile !== null) {
            $result['baselineState'] = $report->isBaselined($run, $index) ? 'unchanged' : 'new';
        }

        return $result;
    }

    /**
     * @return array{uri: string, uriBaseId?: string}
     */
    private static function artifact(string $file): array
    {
        $file = str_replace('\\', '/', $file);

        if (preg_match('~^([A-Za-z]):/~', $file, $drive) === 1) {
            return ['uri' => 'file:///'.$drive[1].':'.self::encode(substr($file, 2))];
        }

        if (str_starts_with($file, '/')) {
            return ['uri' => 'file://'.self::encode($file)];
        }

        return ['uri' => self::encode($file), 'uriBaseId' => '%SRCROOT%'];
    }

    private static function encode(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    private static function level(Severity $severity): string
    {
        return match ($severity) {
            Severity::Critical, Severity::High => 'error',
            Severity::Medium => 'warning',
            Severity::Low, Severity::Suggestion => 'note',
        };
    }

    private function helpText(Check $check, string $verify): string
    {
        $lines = [$check->why(), '', 'Fix:'];

        foreach ($check->fixSteps() as $number => $step) {
            $lines[] = sprintf('%d. %s', $number + 1, $step);
        }

        $lines[] = '';
        $lines[] = 'Verify: '.$verify;

        return implode("\n", $lines);
    }

    private function helpMarkdown(Check $check, string $verify): string
    {
        $lines = ['**'.$check->title().'**', '', $check->why(), '', '**Fix**', ''];

        foreach ($check->fixSteps() as $number => $step) {
            $lines[] = sprintf('%d. %s', $number + 1, $step);
        }

        $lines[] = '';
        $lines[] = '**Verify:** `'.$verify.'`';
        $lines[] = '';
        $lines[] = sprintf('[Documentation](%s)', Scorecard::docsUrl($check->id()));

        return implode("\n", $lines);
    }

    private static function limit(string $text): string
    {
        return mb_strlen($text) <= self::MAX_DESCRIPTION ? $text : mb_substr($text, 0, self::MAX_DESCRIPTION - 1).'…';
    }
}
