<?php

namespace Jtargosz\Scorecard\Checks\Security;

use DateTimeImmutable;
use Jtargosz\Scorecard\Dependencies\SupportPolicy;
use Jtargosz\Scorecard\Engine\Context;

final class PhpEol extends VersionSupport
{
    public function id(): string
    {
        return 'php-eol';
    }

    public function title(): string
    {
        return 'PHP still gets security fixes';
    }

    public function why(): string
    {
        return 'After the end of security fixes, vulnerabilities found in this PHP version are no longer patched. The check reads the PHP that runs the command; make sure the web server (PHP-FPM) uses the same version.';
    }

    public function fixSteps(): array
    {
        return [
            'Upgrade PHP to a supported version, see https://www.php.net/supported-versions.php, on the servers and in CI.',
            'Raise the "php" requirement in composer.json to match and run `composer update`.',
        ];
    }

    protected function label(Context $context): string
    {
        return 'PHP '.$this->minor($context);
    }

    protected function securityUntil(Context $context, SupportPolicy $policy): ?DateTimeImmutable
    {
        return $policy->phpSecurityUntil($this->minor($context));
    }

    private function minor(Context $context): string
    {
        $version = $context->options['php_version'] ?? PHP_VERSION;

        return implode('.', array_slice(explode('.', (string) $version), 0, 2));
    }
}
