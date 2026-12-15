<?php

namespace Jtargosz\Scorecard\Engine;

use Illuminate\Contracts\Container\Container;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\Performance\AutoloaderOptimized;
use Jtargosz\Scorecard\Checks\Performance\CacheDriver;
use Jtargosz\Scorecard\Checks\Performance\ConfigCached;
use Jtargosz\Scorecard\Checks\Performance\EventsCached;
use Jtargosz\Scorecard\Checks\Performance\LazyLoadingPrevention;
use Jtargosz\Scorecard\Checks\Performance\LogLevel;
use Jtargosz\Scorecard\Checks\Performance\NoDevDependencies;
use Jtargosz\Scorecard\Checks\Performance\QueueDriver;
use Jtargosz\Scorecard\Checks\Performance\RoutesCached;
use Jtargosz\Scorecard\Checks\Reliability\AbandonedDependencies;
use Jtargosz\Scorecard\Checks\Reliability\CachePrefix;
use Jtargosz\Scorecard\Checks\Reliability\DebugCallsLeft;
use Jtargosz\Scorecard\Checks\Reliability\EnvCallOutsideConfig;
use Jtargosz\Scorecard\Checks\Reliability\PendingMigrations;
use Jtargosz\Scorecard\Checks\Reliability\QueueRetryAfter;
use Jtargosz\Scorecard\Checks\Reliability\RouteActionsExist;
use Jtargosz\Scorecard\Checks\Reliability\SessionDriver;
use Jtargosz\Scorecard\Checks\Reliability\StorageLink;
use Jtargosz\Scorecard\Checks\Reliability\WritableStorage;
use Jtargosz\Scorecard\Checks\Security\AppKeySet;
use Jtargosz\Scorecard\Checks\Security\BladeUnescapedOutput;
use Jtargosz\Scorecard\Checks\Security\CommandInjection;
use Jtargosz\Scorecard\Checks\Security\CookieEncryption;
use Jtargosz\Scorecard\Checks\Security\CorsCredentialsWildcard;
use Jtargosz\Scorecard\Checks\Security\CsrfProtection;
use Jtargosz\Scorecard\Checks\Security\DebugModeOff;
use Jtargosz\Scorecard\Checks\Security\DebugToolsProduction;
use Jtargosz\Scorecard\Checks\Security\FrameworkEol;
use Jtargosz\Scorecard\Checks\Security\HashingStrength;
use Jtargosz\Scorecard\Checks\Security\MassAssignmentRequestAll;
use Jtargosz\Scorecard\Checks\Security\PhpEol;
use Jtargosz\Scorecard\Checks\Security\PublicSecretsExposed;
use Jtargosz\Scorecard\Checks\Security\PublicSensitiveFiles;
use Jtargosz\Scorecard\Checks\Security\SessionCookieHttpOnly;
use Jtargosz\Scorecard\Checks\Security\SessionCookieSecure;
use Jtargosz\Scorecard\Checks\Security\SessionSameSite;
use Jtargosz\Scorecard\Checks\Security\SqlInjectionRaw;
use Jtargosz\Scorecard\Checks\Security\UnguardedMassAssignment;
use Jtargosz\Scorecard\Checks\Security\UnsafeUnserialize;
use Jtargosz\Scorecard\Checks\Security\VulnerableDependencies;

final class CheckRegistry
{
    /** @var list<class-string<Check>> */
    public const BUILT_IN = [
        // Security
        AppKeySet::class,
        DebugModeOff::class,
        PublicSecretsExposed::class,
        PublicSensitiveFiles::class,
        CsrfProtection::class,
        CookieEncryption::class,
        SessionCookieHttpOnly::class,
        SessionCookieSecure::class,
        SessionSameSite::class,
        CorsCredentialsWildcard::class,
        HashingStrength::class,
        DebugToolsProduction::class,
        SqlInjectionRaw::class,
        MassAssignmentRequestAll::class,
        UnguardedMassAssignment::class,
        CommandInjection::class,
        UnsafeUnserialize::class,
        BladeUnescapedOutput::class,
        VulnerableDependencies::class,
        FrameworkEol::class,
        PhpEol::class,
        // Performance
        ConfigCached::class,
        RoutesCached::class,
        EventsCached::class,
        AutoloaderOptimized::class,
        NoDevDependencies::class,
        CacheDriver::class,
        LogLevel::class,
        QueueDriver::class,
        LazyLoadingPrevention::class,
        // Reliability
        WritableStorage::class,
        EnvCallOutsideConfig::class,
        DebugCallsLeft::class,
        RouteActionsExist::class,
        SessionDriver::class,
        StorageLink::class,
        CachePrefix::class,
        QueueRetryAfter::class,
        PendingMigrations::class,
        AbandonedDependencies::class,
    ];

    /**
     * @param  list<class-string<Check>>  $classes
     */
    public function __construct(
        private Container $container,
        private array $classes = self::BUILT_IN,
    ) {}

    /**
     * @return list<Check>
     */
    public function all(): array
    {
        return array_map(fn (string $class): Check => $this->container->make($class), $this->classes);
    }
}
