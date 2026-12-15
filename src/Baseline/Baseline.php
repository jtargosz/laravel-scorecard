<?php

namespace Jtargosz\Scorecard\Baseline;

use JsonException;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Report\JsonRenderer;
use Jtargosz\Scorecard\Report\Report;
use RuntimeException;

/**
 * Issues known when the baseline was recorded. Issues in the baseline still
 * count in the score, they only do not fail CI with --fail-on.
 */
final class Baseline
{
    public const SCHEMA_VERSION = 1;

    /**
     * @param  array<string, string>  $entries  fingerprint => check id
     */
    public function __construct(private array $entries) {}

    /**
     * @throws RuntimeException when the file is not a valid baseline
     */
    public static function load(string $path): self
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('the file is not readable');
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('it is not valid JSON');
        }

        if (! is_array($data) || ($data['schemaVersion'] ?? null) !== self::SCHEMA_VERSION || ! is_array($data['issues'] ?? null)) {
            throw new RuntimeException('it is not a laravel-scorecard baseline, version 1');
        }

        $entries = [];

        foreach ($data['issues'] as $issue) {
            if (is_array($issue) && is_string($issue['fingerprint'] ?? null) && is_string($issue['check'] ?? null)) {
                $entries[$issue['fingerprint']] = $issue['check'];
            }
        }

        return new self($entries);
    }

    public function contains(string $fingerprint): bool
    {
        return isset($this->entries[$fingerprint]);
    }

    /**
     * @return array<string, string> fingerprint => check id
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * Every issue of the failed checks, sorted so the file diffs cleanly.
     *
     * @return array{tool: string, version: string, schemaVersion: int, issues: list<array{check: string, fingerprint: string, file: string|null, message: string}>}
     */
    public static function fromReport(Report $report): array
    {
        $issues = [];

        foreach ($report->withStatus(Status::Failed) as $run) {
            $fingerprints = $report->fingerprints($run);

            foreach ($run->result->issues as $index => $issue) {
                $issues[] = [
                    'check' => $run->check->id(),
                    'fingerprint' => $fingerprints[$index],
                    'file' => $issue->file !== null ? str_replace('\\', '/', $issue->file) : null,
                    'message' => $issue->message,
                ];
            }
        }

        usort($issues, static fn (array $a, array $b): int => [$a['check'], (string) $a['file'], $a['fingerprint']]
            <=> [$b['check'], (string) $b['file'], $b['fingerprint']]);

        return [
            'tool' => 'laravel-scorecard',
            'version' => $report->toolVersion,
            'schemaVersion' => self::SCHEMA_VERSION,
            'issues' => $issues,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function encode(array $payload): string
    {
        // Only the fingerprints match issues, so a replaced byte in a message does no harm.
        return json_encode($payload, JsonRenderer::JSON_FLAGS | JSON_THROW_ON_ERROR)."\n";
    }
}
