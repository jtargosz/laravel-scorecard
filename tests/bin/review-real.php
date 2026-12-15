<?php

/*
 * Prints every issue of the real-app reports for review.
 * Usage: php tests/bin/review-real.php build/real/bookstack.json [check-id]
 */

$report = json_decode((string) file_get_contents($argv[1]), true);
$only = $argv[2] ?? null;

printf("Laravel %s, profile %s, scores %s\n", $report['app']['laravel'], $report['profile'], json_encode($report['scores']));

foreach ($report['checks'] as $check) {
    if ($only !== null && $check['id'] !== $only) {
        continue;
    }

    if ($check['status'] === 'error') {
        printf("!! %s crashed: %s\n", $check['id'], $check['reason']);
    }

    if ($check['status'] !== 'failed') {
        continue;
    }

    printf("== %s (%s, %d issues)\n", $check['id'], $check['severity'], count($check['issues']));

    foreach (array_slice($check['issues'], 0, 25) as $issue) {
        $where = $issue['file'] !== null ? $issue['file'].($issue['line'] !== null ? ':'.$issue['line'] : '') : ($issue['configKey'] ?? '');
        printf("   %s | %s | %s\n", $where, $issue['message'], (string) $issue['snippet']);
    }
}

foreach ($report['notes'] as $note) {
    echo 'note: ', $note, PHP_EOL;
}
