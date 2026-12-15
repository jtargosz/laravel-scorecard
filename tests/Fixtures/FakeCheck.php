<?php

namespace Jtargosz\Scorecard\Tests\Fixtures;

use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Engine\Context;
use Throwable;

final class FakeCheck extends Check
{
    public function __construct(
        private string $checkId = 'fake',
        private Category $checkCategory = Category::Security,
        private Severity $checkSeverity = Severity::Medium,
        private ?CheckResult $result = null,
        private bool $onlyInProduction = false,
        private ?Throwable $throws = null,
        private bool $network = false,
        private bool $database = false,
        private ?Throwable $titleThrows = null,
    ) {}

    public function needsDatabase(): bool
    {
        return $this->database;
    }

    public function id(): string
    {
        return $this->checkId;
    }

    public function title(): string
    {
        // Only renderers read the title, so this fails while the report is written.
        if ($this->titleThrows !== null) {
            throw $this->titleThrows;
        }

        return 'Fake check '.$this->checkId;
    }

    public function category(): Category
    {
        return $this->checkCategory;
    }

    public function severity(): Severity
    {
        return $this->checkSeverity;
    }

    public function why(): string
    {
        return 'Used in tests.';
    }

    public function fixSteps(): array
    {
        return ['Fix '.$this->checkId.'.'];
    }

    public function productionOnly(): bool
    {
        return $this->onlyInProduction;
    }

    public function needsNetwork(): bool
    {
        return $this->network;
    }

    public function run(Context $context): CheckResult
    {
        if ($this->throws !== null) {
            throw $this->throws;
        }

        return $this->result ?? CheckResult::passed();
    }
}
