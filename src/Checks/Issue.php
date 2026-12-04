<?php

namespace Jtargosz\Scorecard\Checks;

/**
 * One problem found by a check. Messages describe the problem and never
 * contain secret values such as APP_KEY, passwords or tokens.
 */
final class Issue
{
    public function __construct(
        public readonly string $message,
        public readonly ?string $file = null,
        public readonly ?int $line = null,
        public readonly ?string $snippet = null,
        public readonly ?string $configKey = null,
    ) {}

    public function location(): ?string
    {
        if ($this->file !== null) {
            return $this->line !== null ? $this->file.':'.$this->line : $this->file;
        }

        return $this->configKey !== null ? 'config '.$this->configKey : null;
    }
}
