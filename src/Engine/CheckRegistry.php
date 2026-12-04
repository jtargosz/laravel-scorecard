<?php

namespace Jtargosz\Scorecard\Engine;

use Illuminate\Contracts\Container\Container;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\Performance\ConfigCached;
use Jtargosz\Scorecard\Checks\Reliability\WritableStorage;
use Jtargosz\Scorecard\Checks\Security\AppKeySet;

final class CheckRegistry
{
    /** @var list<class-string<Check>> */
    public const BUILT_IN = [
        AppKeySet::class,
        ConfigCached::class,
        WritableStorage::class,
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
