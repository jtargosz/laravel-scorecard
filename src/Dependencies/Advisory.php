<?php

namespace Jtargosz\Scorecard\Dependencies;

final class Advisory
{
    private const SEVERITY_RANK = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];

    public function __construct(
        public readonly string $package,
        public readonly string $title,
        public readonly ?string $cve = null,
        public readonly ?string $link = null,
        public readonly ?string $severity = null,
    ) {}

    /** Lower is more severe, unknown severity last. */
    public function rank(): int
    {
        return self::SEVERITY_RANK[$this->severity ?? ''] ?? 4;
    }

    public function describe(): string
    {
        return $this->title.($this->cve !== null ? ' ('.$this->cve.')' : '');
    }
}
