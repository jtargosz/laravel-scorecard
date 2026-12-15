<?php

namespace Jtargosz\Scorecard\Tests\Fixtures;

use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;

final class FakeComposerAudit implements ComposerAudit
{
    public int $calls = 0;

    public ?string $composer = null;

    public function __construct(private AuditResult $result) {}

    public function audit(string $basePath, ?string $composer = null): AuditResult
    {
        $this->calls++;
        $this->composer = $composer;

        return $this->result;
    }
}
