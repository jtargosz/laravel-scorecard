<?php

namespace Jtargosz\Scorecard\Tests\Fixtures;

use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;

final class FakeComposerAudit implements ComposerAudit
{
    public int $calls = 0;

    public ?string $composer = null;

    public ?bool $package = null;

    public ?string $basePath = null;

    public function __construct(private AuditResult $result) {}

    public function audit(string $basePath, ?string $composer = null, bool $package = false): AuditResult
    {
        $this->calls++;
        $this->composer = $composer;
        $this->package = $package;
        $this->basePath = $basePath;

        return $this->result;
    }
}
