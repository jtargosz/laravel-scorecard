<?php

/*
 * Checks an HTML report: well-formed, the policy allows only its own
 * stylesheet, and nothing in it can run code or load anything.
 *
 * Usage: php tests/bin/check-html.php scorecard.html
 */

$path = $argv[1] ?? null;

if ($path === null || ! is_file($path)) {
    fwrite(STDERR, "Usage: php tests/bin/check-html.php scorecard.html\n");
    exit(2);
}

$html = (string) file_get_contents($path);
$problems = [];

libxml_use_internal_errors(true);
$document = new DOMDocument;

if (! $document->loadXML($html, LIBXML_NONET)) {
    $errors = array_map(static fn (LibXMLError $error): string => trim($error->message).' on line '.$error->line, libxml_get_errors());
    fwrite(STDERR, "The report is not well-formed:\n".implode("\n", array_slice($errors, 0, 10))."\n");
    exit(1);
}

$xpath = new DOMXPath($document);

preg_match('~<style>(.*)</style>~s', $html, $style);
$meta = $xpath->query('//*[local-name()="meta"][@http-equiv="Content-Security-Policy"]')->item(0);
$csp = $meta instanceof DOMElement ? $meta->getAttribute('content') : '';

if (! str_contains($csp, "default-src 'none'")) {
    $problems[] = "The policy does not start from default-src 'none'.";
}

if (! isset($style[1]) || ! str_contains($csp, "'sha256-".base64_encode(hash('sha256', $style[1], true))."'")) {
    $problems[] = 'The policy does not allow the stylesheet by its hash.';
}

$active = $xpath->query('//*[local-name()="script" or local-name()="img" or local-name()="iframe" or local-name()="object" or local-name()="embed" or local-name()="link" or local-name()="form"]');
if ($active->length > 0) {
    $problems[] = sprintf('%d elements that run or load something.', $active->length);
}

$loaders = $xpath->query('//*[local-name()="base" or local-name()="use" or local-name()="foreignObject" or local-name()="image"] | //*[local-name()="meta"][translate(@http-equiv, "REFSH", "refsh")="refresh"]');
if ($loaders->length > 0) {
    $problems[] = sprintf('%d base, use, foreignObject, image or meta refresh elements.', $loaders->length);
}

$attributes = $xpath->query('//@style | //@src | //@*[starts-with(local-name(), "on")] | //@*[local-name()="href" and namespace-uri()!=""]');
if ($attributes->length > 0) {
    $problems[] = sprintf('%d style, src, event or xlink:href attributes.', $attributes->length);
}

foreach ($xpath->query('//@href') as $href) {
    if (preg_match('~^(#[a-z-]+|https://)~', (string) $href->nodeValue) !== 1) {
        $problems[] = 'A link that is neither https nor an anchor: '.$href->nodeValue;
    }
}

$checks = $xpath->query('//*[local-name()="details"][@class="check"]')->length;
printf("HTML: %d bytes, %d checks with issues\n", strlen($html), $checks);

if ($problems !== []) {
    fwrite(STDERR, implode("\n", $problems)."\n");
    exit(1);
}

echo "OK\n";
