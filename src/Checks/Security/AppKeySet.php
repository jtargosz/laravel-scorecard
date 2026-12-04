<?php

namespace Jtargosz\Scorecard\Checks\Security;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;

final class AppKeySet extends Check
{
    /** Key length in bytes for each cipher Laravel's encrypter supports. */
    private const KEY_LENGTHS = [
        'aes-128-cbc' => 16,
        'aes-256-cbc' => 32,
        'aes-128-gcm' => 16,
        'aes-256-gcm' => 32,
    ];

    public function id(): string
    {
        return 'app-key-set';
    }

    public function title(): string
    {
        return 'Application key is set and valid';
    }

    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function why(): string
    {
        return 'Laravel encrypts cookies, sessions and encrypted casts with APP_KEY. Without a valid key encryption fails, and a missing or guessable key lets attackers read and forge encrypted data.';
    }

    public function fixSteps(): array
    {
        return [
            'Run `php artisan key:generate` to create a new key in your local .env.',
            'In production, set APP_KEY in the server environment. Generate it once and keep it: a new key logs everyone out and makes existing encrypted data unreadable.',
        ];
    }

    public function run(Context $context): CheckResult
    {
        $key = $context->config('app.key');

        if (! is_string($key) || trim($key) === '') {
            return CheckResult::failed(new Issue('APP_KEY is not set.', configKey: 'app.key'));
        }

        $cipher = strtolower((string) $context->config('app.cipher', 'AES-256-CBC'));

        if (! isset(self::KEY_LENGTHS[$cipher])) {
            return CheckResult::failed(new Issue(
                'The cipher in app.cipher is not supported by Laravel. Use AES-256-CBC or AES-256-GCM.',
                configKey: 'app.cipher'
            ));
        }

        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        $expected = self::KEY_LENGTHS[$cipher];

        // Report the expected length only: the key itself never leaves this method.
        if ($raw === false || strlen($raw) !== $expected) {
            return CheckResult::failed(new Issue(
                sprintf('APP_KEY has the wrong length for %s. It must be %d bytes.', strtoupper($cipher), $expected),
                configKey: 'app.key'
            ));
        }

        return CheckResult::passed();
    }
}
