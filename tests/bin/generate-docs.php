<?php

/*
 * Writes docs/checks/*.md from the check metadata.
 * Usage: composer docs   (or php tests/bin/generate-docs.php)
 */

use Jtargosz\Scorecard\Docs\CheckDocs;
use Jtargosz\Scorecard\Engine\CheckRegistry;

require __DIR__.'/../../vendor/autoload.php';

$directory = __DIR__.'/../../'.CheckDocs::DIRECTORY;
$checks = array_map(static fn (string $class) => new $class, CheckRegistry::BUILT_IN);
$files = (new CheckDocs)->files($checks);

if (! is_dir($directory)) {
    mkdir($directory, 0775, true);
}

foreach (glob($directory.'/*.md') ?: [] as $existing) {
    if (! isset($files[basename($existing)])) {
        unlink($existing);
        echo 'Removed ', basename($existing), PHP_EOL;
    }
}

foreach ($files as $name => $contents) {
    file_put_contents($directory.'/'.$name, $contents);
}

printf("Wrote %d files to %s\n", count($files), CheckDocs::DIRECTORY);
