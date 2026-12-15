<?php

namespace Jtargosz\Scorecard\Dependencies;

interface ComposerAudit
{
    /**
     * Audits the locked dependencies of the project in $basePath.
     *
     * @param  string|null  $composer  path to composer or composer.phar, null to find it
     */
    public function audit(string $basePath, ?string $composer = null): AuditResult;
}
