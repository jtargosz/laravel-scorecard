<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Security\AppKeySet;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Tests\TestCase;

class AppKeySetTest extends TestCase
{
    public function test_it_passes_with_a_generated_key(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.cipher' => 'AES-256-CBC']);

        $this->assertSame(Status::Passed, $this->runCheck(new AppKeySet)->status);
    }

    public function test_it_passes_with_a_plain_key_of_the_right_length(): void
    {
        config(['app.key' => str_repeat('k', 16), 'app.cipher' => 'aes-128-gcm']);

        $this->assertSame(Status::Passed, $this->runCheck(new AppKeySet)->status);
    }

    public function test_it_fails_when_the_key_is_missing(): void
    {
        config(['app.key' => '']);

        $result = $this->runCheck(new AppKeySet);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('APP_KEY is not set.', $result->issues[0]->message);
        $this->assertSame('app.key', $result->issues[0]->configKey);
    }

    public function test_it_fails_on_a_wrong_length_without_leaking_the_key(): void
    {
        $key = 'base64:'.base64_encode('too-short-secret');
        config(['app.key' => $key, 'app.cipher' => 'AES-256-CBC']);

        $result = $this->runCheck(new AppKeySet);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringContainsString('must be 32 bytes', $result->issues[0]->message);
        $this->assertStringNotContainsString('too-short-secret', $result->issues[0]->message);
        $this->assertStringNotContainsString($key, $result->issues[0]->message);
    }

    public function test_it_fails_on_invalid_base64(): void
    {
        config(['app.key' => 'base64:***not base64***']);

        $this->assertSame(Status::Failed, $this->runCheck(new AppKeySet)->status);
    }

    public function test_it_fails_on_an_unsupported_cipher(): void
    {
        config(['app.key' => str_repeat('k', 32), 'app.cipher' => 'des']);

        $result = $this->runCheck(new AppKeySet);

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('app.cipher', $result->issues[0]->configKey);
    }
}
