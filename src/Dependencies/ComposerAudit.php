<?php

namespace Jtargosz\Scorecard\Dependencies;

interface ComposerAudit
{
    /**
     * Audits the locked dependencies of the project in $basePath. For a
     * package, which has no lock file, it audits the installed packages it
     * needs at runtime, without the dev ones.
     *
     * @param  string|null  $composer  path to composer or composer.phar, null to find it
     */
    public function audit(string $basePath, ?string $composer = null, bool $package = false): AuditResult;
}
