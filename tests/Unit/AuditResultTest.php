<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Dependencies\AuditResult;
use PHPUnit\Framework\TestCase;

class AuditResultTest extends TestCase
{
    public function test_it_reads_advisories_and_abandoned_packages(): void
    {
        $result = AuditResult::fromJson((string) json_encode([
            'advisories' => [
                'laravel/framework' => [
                    ['packageName' => 'laravel/framework', 'title' => 'Medium thing', 'cve' => 'CVE-2025-1', 'link' => 'https://x', 'severity' => 'medium'],
                    ['packageName' => 'laravel/framework', 'title' => 'Bad thing', 'cve' => 'CVE-2025-2', 'severity' => 'HIGH'],
                ],
                'guzzlehttp/guzzle' => [
                    ['packageName' => 'guzzlehttp/guzzle', 'title' => 'No severity', 'cve' => null],
                ],
            ],
            'abandoned' => ['swiftmailer/swiftmailer' => 'symfony/mailer', 'fruitcake/laravel-cors' => null],
        ]));

        $this->assertNull($result->failure);
        $this->assertCount(3, $result->advisories);
        $this->assertSame(['fruitcake/laravel-cors' => null, 'swiftmailer/swiftmailer' => 'symfony/mailer'], $result->abandoned);

        $byPackage = $result->byPackage();
        $this->assertSame(['guzzlehttp/guzzle', 'laravel/framework'], array_keys($byPackage));
        $this->assertSame('Bad thing (CVE-2025-2)', $byPackage['laravel/framework'][0]->describe(), 'most severe first');
        $this->assertSame('high', $byPackage['laravel/framework'][0]->severity);
        $this->assertSame('No severity', $byPackage['guzzlehttp/guzzle'][0]->describe());
    }

    public function test_it_reads_advisories_keyed_by_number(): void
    {
        $result = AuditResult::fromJson('{"advisories": {"a/b": {"0": {"title": "T", "cve": "CVE-1"}}}}');

        $this->assertSame('a/b', $result->advisories[0]->package);
        $this->assertSame('T (CVE-1)', $result->advisories[0]->describe());
    }

    public function test_no_advisories(): void
    {
        $result = AuditResult::fromJson('{"advisories": [], "abandoned": []}');

        $this->assertNull($result->failure);
        $this->assertSame([], $result->advisories);
        $this->assertSame([], $result->abandoned);
    }

    public function test_text_before_the_json_is_ignored(): void
    {
        $result = AuditResult::fromJson("Warning: something\n{\"advisories\": {}}");

        $this->assertNull($result->failure);
    }

    public function test_output_that_is_not_json_is_a_failure(): void
    {
        $this->assertSame('composer audit did not return JSON.', AuditResult::fromJson('Command "audit" is not defined.')->failure);
        $this->assertSame('composer audit did not return JSON.', AuditResult::fromJson('{broken')->failure);
    }
}
