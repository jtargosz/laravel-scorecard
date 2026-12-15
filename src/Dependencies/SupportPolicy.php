<?php

namespace Jtargosz\Scorecard\Dependencies;

use DateTimeImmutable;

/**
 * End-of-support dates from src/Data/support-policy.php.
 */
final class SupportPolicy
{
    /** Days before the end of security fixes when a note is added. */
    public const WARN_DAYS = 120;

    /**
     * @param  array{verified_at: string, laravel: array<int, array{released: string, security_until: string}>, php: array<string, array{released: string, security_until: string}>}  $data
     */
    public function __construct(private array $data) {}

    public static function load(): self
    {
        /** @var array{verified_at: string, laravel: array<int, array{released: string, security_until: string}>, php: array<string, array{released: string, security_until: string}>} $data */
        $data = require __DIR__.'/../Data/support-policy.php';

        return new self($data);
    }

    public function verifiedAt(): string
    {
        return $this->data['verified_at'];
    }

    /**
     * End of security fixes for a Laravel major version. Null when the
     * version is newer than the data, which means it is still supported.
     */
    public function laravelSecurityUntil(int $major): ?DateTimeImmutable
    {
        $entry = $this->data['laravel'][$major] ?? null;

        return $entry === null ? null : new DateTimeImmutable($entry['security_until']);
    }

    public function phpSecurityUntil(string $minor): ?DateTimeImmutable
    {
        $entry = $this->data['php'][$minor] ?? null;

        return $entry === null ? null : new DateTimeImmutable($entry['security_until']);
    }
}
