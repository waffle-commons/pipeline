<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Pipeline\Fixture;

use Waffle\Commons\Contracts\Health\HealthCheckInterface;
use Waffle\Commons\Contracts\Health\HealthResult;

/**
 * A probe that answers after a fixed delay: a dependency that is slow (by default up, not down).
 */
final readonly class SlowHealthCheck implements HealthCheckInterface
{
    /** @param int<0, max> $delayMicroseconds */
    public function __construct(
        private string $name,
        private int $delayMicroseconds,
        private ?HealthResult $result = null,
    ) {}

    #[\Override]
    public function name(): string
    {
        return $this->name;
    }

    #[\Override]
    public function isCritical(): bool
    {
        return true;
    }

    #[\Override]
    public function check(): HealthResult
    {
        usleep($this->delayMicroseconds);

        return $this->result ?? HealthResult::up();
    }
}
