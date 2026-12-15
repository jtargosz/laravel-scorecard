<?php

/*
 * Checks the JSON report of a fresh laravel/laravel skeleton.
 *
 * Usage:
 *   php tests/bin/check-skeleton-report.php report.json
 *       Valid against the schema, no crashed or failed checks, every score 100.
 *
 *   php tests/bin/check-skeleton-report.php report.json --expect-failed=a,b
 *       Valid, no crashed checks, and exactly these checks failed.
 *
 *   php tests/bin/check-skeleton-report.php report.json --expect-score=performance:100
 *       Also requires a category score.
 */

use Jtargosz\Scorecard\Tests\Fixtures\ReportSchema;

require __DIR__.'/../../vendor/autoload.php';

$path = $argv[1] ?? null;
$expectFailed = null;
$expectScores = [];

foreach (array_slice($argv, 2) as $argument) {
    if (str_starts_with($argument, '--expect-failed=')) {
        $list = substr($argument, strlen('--expect-failed='));
        $expectFailed = $list === '' ? [] : explode(',', $list);
        sort($expectFailed);
    } elseif (str_starts_with($argument, '--expect-score=')) {
        [$category, $score] = explode(':', substr($argument, strlen('--expect-score=')), 2);
        $expectScores[$category] = (int) $score;
    }
}

if ($path === null || ! is_file($path)) {
    fwrite(STDERR, "Usage: php tests/bin/check-skeleton-report.php report.json [--expect-failed=ids] [--expect-score=category:score]\n");
    exit(2);
}

$json = (string) file_get_contents($path);
$problems = [];

$schemaErrors = ReportSchema::errors($json);
if ($schemaErrors !== null) {
    $problems[] = "Report does not match the schema:\n".$schemaErrors;
}

$report = json_decode($json, true);
$failed = [];

foreach ($report['checks'] ?? [] as $check) {
    if ($check['status'] === 'error') {
        $problems[] = sprintf('Check %s crashed: %s', $check['id'], $check['reason']);
    }

    // Suggestions never change the score and a fresh app may well get them.
    if ($check['status'] === 'failed' && $check['severity'] !== 'suggestion') {
        $failed[] = $check['id'];
    }
}

foreach ($report['notes'] ?? [] as $note) {
    $problems[] = 'Unexpected note on a fresh skeleton: '.$note;
}

sort($failed);

if ($expectFailed === null) {
    foreach ($failed as $id) {
        $problems[] = sprintf('Check %s failed on a fresh skeleton.', $id);
    }

    foreach ($report['scores'] ?? [] as $category => $score) {
        if ($score !== null && $score !== 100) {
            $problems[] = sprintf('Score %s is %d, expected 100.', $category, $score);
        }
    }
} elseif ($failed !== $expectFailed) {
    $problems[] = sprintf("Failed checks differ.\n  expected: %s\n  actual:   %s", implode(',', $expectFailed), implode(',', $failed));
}

foreach ($expectScores as $category => $score) {
    if (($report['scores'][$category] ?? null) !== $score) {
        $problems[] = sprintf('Score %s is %s, expected %d.', $category, var_export($report['scores'][$category] ?? null, true), $score);
    }
}

printf(
    "Laravel %s, PHP %s, %s: security %s, performance %s, reliability %s, overall %s; failed: %s\n",
    $report['app']['laravel'] ?? '?',
    $report['app']['php'] ?? '?',
    $report['profile'] ?? '?',
    $report['scores']['security'] ?? 'n/a',
    $report['scores']['performance'] ?? 'n/a',
    $report['scores']['reliability'] ?? 'n/a',
    $report['scores']['overall'] ?? 'n/a',
    $failed === [] ? 'none' : implode(',', $failed)
);

if ($problems !== []) {
    fwrite(STDERR, implode("\n", $problems)."\n");
    exit(1);
}

echo "OK\n";
