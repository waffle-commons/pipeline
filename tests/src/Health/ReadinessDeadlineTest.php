<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Pipeline\Health;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Waffle\Commons\Contracts\Health\Enum\HealthStatus;
use Waffle\Commons\Contracts\Health\HealthResult;
use Waffle\Commons\Pipeline\Health\CheckOutcome;
use Waffle\Commons\Pipeline\Health\ReadinessProbe;
use Waffle\Commons\Pipeline\Health\ReadinessReport;
use WaffleTests\Commons\Pipeline\AbstractTestCase;
use WaffleTests\Commons\Pipeline\Fixture\RecordingMetrics;
use WaffleTests\Commons\Pipeline\Fixture\SlowHealthCheck;
use WaffleTests\Commons\Pipeline\Fixture\StubHealthCheck;

/**
 * The readiness deadline bounds one `/readyz` evaluation: a probe that answers after it counts as down, and the
 * probes left once it is spent are not run.
 */
#[CoversClass(ReadinessProbe::class)]
final class ReadinessDeadlineTest extends AbstractTestCase
{
    public function testAProbeThatAnswersAfterTheDeadlineCountsAsDownAndTheRestAreNotRun(): void
    {
        $metrics = new RecordingMetrics();
        $report = new ReadinessProbe(
            [
                new SlowHealthCheck('db.pool', 30_000),
                new StubHealthCheck('redis', HealthResult::up(), throws: true),
            ],
            metrics: $metrics,
            deadlineSeconds: 0.01,
        )->run();

        static::assertFalse($report->isReady());
        static::assertCount(2, $report->outcomes);

        $slow = self::outcome($report, 0);
        $skipped = self::outcome($report, 1);
        static::assertSame(HealthStatus::Down, $slow->result->status);
        static::assertSame('The probe answered after the readiness deadline.', $slow->result->detail);
        static::assertGreaterThan(0.01, $slow->durationSeconds);

        // Not run: the stub would have thrown, which reads "The probe threw ...".
        static::assertSame(HealthStatus::Down, $skipped->result->status);
        static::assertSame('Not run: the readiness deadline was spent.', $skipped->result->detail);
        static::assertSame(0.0, $skipped->durationSeconds);

        // Both are exported as down.
        $gauges = array_values(array_filter($metrics->calls, static fn(array $call): bool => $call[0] === 'gauge'));
        static::assertSame([0.0, 0.0], array_column($gauges, 2));
    }

    public function testAProbeThatIsAlreadyDownKeepsItsDetailPastTheDeadline(): void
    {
        $report = new ReadinessProbe([new SlowHealthCheck(
            'db.pool',
            30_000,
            HealthResult::down('connection refused'),
        )], deadlineSeconds: 0.01)->run();

        static::assertFalse($report->isReady());
        static::assertSame('connection refused', self::outcome($report, 0)->result->detail);
    }

    public function testProbesWithinTheDeadlineAreUnaffected(): void
    {
        $report = new ReadinessProbe([
            new StubHealthCheck('db.pool', HealthResult::up()),
            new StubHealthCheck('redis', HealthResult::up()),
        ], deadlineSeconds: 5.0)->run();

        static::assertTrue($report->isReady());
        static::assertSame('', self::outcome($report, 1)->result->detail);
    }

    #[TestWith([0.0])]
    #[TestWith([-1.0])]
    #[TestWith([NAN])]
    #[TestWith([INF])]
    public function testRefusesADeadlineThatBoundsNothing(float $deadline): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ReadinessProbe(deadlineSeconds: $deadline);
    }

    private static function outcome(ReadinessReport $report, int $index): CheckOutcome
    {
        $outcome = $report->outcomes[$index] ?? null;
        static::assertInstanceOf(CheckOutcome::class, $outcome);

        return $outcome;
    }
}
