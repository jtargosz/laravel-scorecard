<?php

/*
 * Checks a SARIF file against the official 2.1.0 schema and the extra rules
 * of GitHub Code Scanning: one location per result, rule ids that exist.
 *
 * Usage: php tests/bin/check-sarif.php scorecard.sarif
 */

use Jtargosz\Scorecard\Tests\Fixtures\SarifSchema;

require __DIR__.'/../../vendor/autoload.php';

$path = $argv[1] ?? null;

if ($path === null || ! is_file($path)) {
    fwrite(STDERR, "Usage: php tests/bin/check-sarif.php scorecard.sarif\n");
    exit(2);
}

$json = (string) file_get_contents($path);
$problems = [];

$errors = SarifSchema::errors($json);
if ($errors !== null) {
    $problems[] = "SARIF does not match the 2.1.0 schema:\n".$errors;
}

$sarif = json_decode($json, true);
$run = $sarif['runs'][0] ?? [];
$rules = array_column($run['tool']['driver']['rules'] ?? [], 'id');

foreach ($run['results'] ?? [] as $number => $result) {
    if (count($result['locations'] ?? []) !== 1) {
        $problems[] = sprintf('Result %d needs exactly one location.', $number);
    }

    if (! in_array($result['ruleId'] ?? null, $rules, true)) {
        $problems[] = sprintf('Result %d points to the unknown rule %s.', $number, $result['ruleId'] ?? '?');
    }
}

printf("SARIF: %d rules, %d results\n", count($rules), count($run['results'] ?? []));

if ($problems !== []) {
    fwrite(STDERR, implode("\n", $problems)."\n");
    exit(1);
}

echo "OK\n";
