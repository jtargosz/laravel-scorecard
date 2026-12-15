<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class HashingStrength extends Check
{
    private const MIN_BCRYPT_ROUNDS = 10;

    /** OWASP minimum for Argon2id: 19 MiB of memory and 2 iterations. */
    private const MIN_ARGON_MEMORY = 19456;

    private const MIN_ARGON_TIME = 2;

    public function id(): string
    {
        return 'hashing-strength';
    }

    public function title(): string
    {
        return 'Password hashing is strong enough';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::Medium;
    }

    public function productionOnly(): bool
    {
        return true;
    }

    public function why(): string
    {
        return 'A low bcrypt cost or too little Argon2 memory makes leaked password hashes fast to crack. Low values are fine in tests, not in production.';
    }

    public function fixSteps(): array
    {
        return [
            'For bcrypt, set BCRYPT_ROUNDS=12 in production (10 at least). Keep low values only in phpunit.xml.',
            'For Argon2, use at least 19456 KiB of memory and 2 iterations (the OWASP minimum).',
            'Existing passwords get the new cost when users log in: automatically on Laravel 11+, with Hash::needsRehash() after login on older versions.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $driver = strtolower((string) $context->config('hashing.driver', 'bcrypt'));

        if ($driver === 'bcrypt') {
            $value = $context->config('hashing.bcrypt.rounds');
            $rounds = $value === null ? self::MIN_BCRYPT_ROUNDS : (int) $value;

            return $rounds < self::MIN_BCRYPT_ROUNDS
                ? CheckResult::failed(new Issue(
                    sprintf('bcrypt uses %d rounds, at least %d are needed.', $rounds, self::MIN_BCRYPT_ROUNDS),
                    configKey: 'hashing.bcrypt.rounds'
                ))
                : CheckResult::passed();
        }

        if ($driver === 'argon' || $driver === 'argon2id') {
            $issues = [];
            $memory = (int) $context->config('hashing.argon.memory', 65536);
            $time = (int) $context->config('hashing.argon.time', 4);

            if ($memory < self::MIN_ARGON_MEMORY) {
                $issues[] = new Issue(
                    sprintf('Argon2 uses %d KiB of memory, at least %d are needed.', $memory, self::MIN_ARGON_MEMORY),
                    configKey: 'hashing.argon.memory'
                );
            }

            if ($time < self::MIN_ARGON_TIME) {
                $issues[] = new Issue(
                    sprintf('Argon2 uses %d iterations, at least %d are needed.', $time, self::MIN_ARGON_TIME),
                    configKey: 'hashing.argon.time'
                );
            }

            return $issues === [] ? CheckResult::passed() : CheckResult::failed(...$issues);
        }

        return CheckResult::skipped(sprintf('Unknown hashing driver "%s".', $driver));
    }
}
