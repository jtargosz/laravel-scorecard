<?php

namespace Jtargosz\Scorecard\Dependencies;

use JsonException;

final class AuditResult
{
    /**
     * @param  list<Advisory>  $advisories
     * @param  array<string, string|null>  $abandoned  package => replacement
     * @param  string|null  $failure  why the audit could not run
     */
    private function __construct(
        public readonly array $advisories,
        public readonly array $abandoned,
        public readonly ?string $failure,
    ) {}

    /**
     * @param  list<Advisory>  $advisories
     * @param  array<string, string|null>  $abandoned
     */
    public static function of(array $advisories, array $abandoned = []): self
    {
        return new self($advisories, $abandoned, null);
    }

    public static function failed(string $reason): self
    {
        return new self([], [], $reason);
    }

    /**
     * Reads the output of `composer audit --format=json`. Composer writes
     * advisories as a list per package, older versions as an object keyed
     * by number, both are accepted.
     */
    public static function fromJson(string $json): self
    {
        $start = strpos($json, '{');

        try {
            $data = $start === false ? null : json_decode(substr($json, $start), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $data = null;
        }

        if (! is_array($data)) {
            return self::failed('composer audit did not return JSON.');
        }

        $advisories = [];

        foreach ((array) ($data['advisories'] ?? []) as $package => $entries) {
            foreach ((array) $entries as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $severity = isset($entry['severity']) && is_string($entry['severity']) ? strtolower($entry['severity']) : null;

                $advisories[] = new Advisory(
                    (string) ($entry['packageName'] ?? $package),
                    (string) ($entry['title'] ?? 'Security advisory'),
                    isset($entry['cve']) && is_string($entry['cve']) && $entry['cve'] !== '' ? $entry['cve'] : null,
                    isset($entry['link']) && is_string($entry['link']) && $entry['link'] !== '' ? $entry['link'] : null,
                    $severity,
                );
            }
        }

        $abandoned = [];

        foreach ((array) ($data['abandoned'] ?? []) as $package => $replacement) {
            $abandoned[(string) $package] = is_string($replacement) && $replacement !== '' ? $replacement : null;
        }

        ksort($abandoned);

        return self::of($advisories, $abandoned);
    }

    /**
     * @return array<string, list<Advisory>> package => advisories, most severe first
     */
    public function byPackage(): array
    {
        $packages = [];

        foreach ($this->advisories as $advisory) {
            $packages[$advisory->package][] = $advisory;
        }

        ksort($packages);

        foreach ($packages as &$advisories) {
            usort($advisories, static fn (Advisory $a, Advisory $b): int => $a->rank() <=> $b->rank());
        }

        return $packages;
    }
}
