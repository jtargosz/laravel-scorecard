<?php

/*
 * Downloads the official SARIF 2.1.0 JSON schema used by the SARIF tests.
 * Usage: php tests/bin/fetch-sarif-schema.php
 */

$sources = [
    'https://raw.githubusercontent.com/oasis-tcs/sarif-spec/main/sarif-2.1/schema/sarif-schema-2.1.0.json',
    'https://json.schemastore.org/sarif-2.1.0.json',
];

$target = __DIR__.'/../Fixtures/sarif-schema-2.1.0.json';

foreach ($sources as $url) {
    $schema = @file_get_contents($url);

    if (is_string($schema) && is_array(json_decode($schema, true))) {
        file_put_contents($target, $schema);
        printf("Saved %s (%d bytes) from %s\n", basename($target), strlen($schema), $url);
        exit(0);
    }

    fwrite(STDERR, "Could not download {$url}\n");
}

exit(1);
