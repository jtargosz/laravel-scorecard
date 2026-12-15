<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Compat\ComposerInfo;
use PHPUnit\Framework\TestCase;

class ComposerInfoTest extends TestCase
{
    public function test_a_given_package_list_answers_without_composer(): void
    {
        $composer = new ComposerInfo(false, null, null, ['Mews/Purifier']);

        $this->assertTrue($composer->isInstalled('mews/purifier'));
        $this->assertFalse($composer->isInstalled('stevebauman/purify'));
    }

    public function test_without_a_list_it_asks_the_installed_packages(): void
    {
        $composer = new ComposerInfo(false, null, null);

        $this->assertTrue($composer->isInstalled('nikic/php-parser'));
        $this->assertFalse($composer->isInstalled('no-such/package'));
    }
}
