<?php

namespace Jtargosz\Scorecard\Scoring;

use Jtargosz\Scorecard\Checks\Category;

final class Scores
{
    /**
     * @param  array<string, int|null>  $categories  keyed by Category value, null means n/a
     */
    public function __construct(
        private array $categories,
        public readonly ?int $overall,
    ) {}

    public function category(Category $category): ?int
    {
        return $this->categories[$category->value] ?? null;
    }
}
