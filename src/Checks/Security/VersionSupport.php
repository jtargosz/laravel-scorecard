<?php

namespace Jtargosz\Scorecard\Checks\Security;

use DateTimeImmutable;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Dependencies\SupportPolicy;
use Jtargosz\Scorecard\Engine\Context;

/**
 * Shared logic of framework-eol and php-eol.
 */
abstract class VersionSupport extends Check
{
    public function category(): Category
    {
        return Category::Security;
    }

    public function severity(): Severity
    {
        return Severity::High;
    }

    /** "Laravel 10" or "PHP 8.1". */
    abstract protected function label(Context $context): string;

    abstract protected function securityUntil(Context $context, SupportPolicy $policy): ?DateTimeImmutable;

    /**
     * A sentence that points to the next upgrade step, added to the issue
     * and the note. Null when there is no single guide to point to.
     */
    protected function nextStep(Context $context): ?string
    {
        return null;
    }

    public function run(Context $context): CheckResult
    {
        $policy = $context->app->bound(SupportPolicy::class)
            ? $context->app->make(SupportPolicy::class)
            : SupportPolicy::load();

        $until = $this->securityUntil($context, $policy);
        $label = $this->label($context);

        if ($until === null) {
            // Newer than the support data, so still supported.
            return CheckResult::passed();
        }

        $now = $context->now()->setTime(0, 0);
        $next = $this->nextStep($context);
        $next = $next === null ? '' : ' '.$next;

        if ($now > $until) {
            return CheckResult::failed(new Issue(sprintf(
                '%s stopped getting security fixes on %s.%s',
                $label,
                $until->format('j F Y'),
                $next
            )));
        }

        $days = (int) $now->diff($until)->days;

        if ($days <= SupportPolicy::WARN_DAYS) {
            $context->note(sprintf(
                '%s stops getting security fixes on %s, in %d %s. Plan the upgrade.%s',
                $label,
                $until->format('j F Y'),
                $days,
                $days === 1 ? 'day' : 'days',
                $next
            ));
        }

        return CheckResult::passed();
    }
}
