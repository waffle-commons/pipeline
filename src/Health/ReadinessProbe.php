<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Health;

use InvalidArgumentException;
use Throwable;
use Waffle\Commons\Contracts\Health\Enum\HealthStatus;
use Waffle\Commons\Contracts\Health\HealthCheckInterface;
use Waffle\Commons\Contracts\Health\HealthResult;
use Waffle\Commons\Contracts\Telemetry\Metrics\MetricsRegistryInterface;

/**
 * Runs the registered probes for `/readyz` ([OPS-01], RFC-023 §3.2).
 *
 * Each probe is timed here, not by the probe itself, and the durations go to `/waffle-metrics`
 * (RFC-023 §5.4). A probe listed in `waffle.health.required` counts as critical, and a required name with
 * no probe makes the instance not ready. Nothing is cached between two calls: every `/readyz` asks again.
 *
 * Graceful shutdown (RFC-023 §5.1): the pod's `preStop` hook creates the drain marker, then sleeps while
 * Kubernetes stops routing to it. As long as the marker exists the instance reports not ready without
 * running any probe, while PHP keeps serving every other request; SIGTERM then follows and Caddy's
 * `grace_period` drains what is in flight.
 *
 * The optional deadline bounds one evaluation (RFC-023 §3.2: a hung dependency yields not-ready, not a hung
 * probe). The probes run one after the other; a probe that answers after the deadline counts as down, and
 * once it is spent the probes left are reported down without being run. PHP cannot interrupt a call that
 * blocks, so the bound on a single probe stays the timeout of the connection it uses (a read or statement
 * timeout, not only a connect timeout); the deadline keeps several slow probes from adding up.
 */
final readonly class ReadinessProbe
{
    public const string DURATION_METRIC = 'waffle_health_check_duration_seconds';

    public const string UP_METRIC = 'waffle_health_check_up';

    /**
     * @param list<HealthCheckInterface> $checks   The registered probes; their names must be unique.
     * @param list<string>               $required    The names in `waffle.health.required`.
     * @param string|null                $drainMarker The file whose presence means "draining"
     *                                                (`waffle.health.drain_marker`); null disables it.
     * @param float|null                 $deadlineSeconds The time budget of one evaluation, below the
     *                                                    orchestrator's probe `timeoutSeconds`; null: unbounded.
     *
     * @throws InvalidArgumentException When two probes share a name, or the deadline is not a positive,
     *                                  finite number of seconds.
     */
    public function __construct(
        private array $checks = [],
        private array $required = [],
        private ?MetricsRegistryInterface $metrics = null,
        private ?string $drainMarker = null,
        private ?float $deadlineSeconds = null,
    ) {
        if ($deadlineSeconds !== null && !($deadlineSeconds > 0.0 && is_finite($deadlineSeconds))) {
            throw new InvalidArgumentException('The readiness deadline must be a positive, finite number of seconds.');
        }

        $seen = [];
        foreach ($checks as $check) {
            $name = $check->name();
            if (array_key_exists($name, $seen)) {
                throw new InvalidArgumentException('Two health checks are both named "' . $name . '".');
            }

            $seen[$name] = true;
        }
    }

    public function run(): ReadinessReport
    {
        if ($this->drainMarker !== null && is_file($this->drainMarker)) {
            return new ReadinessReport([], [], draining: true);
        }

        $outcomes = [];
        $registered = [];
        $runStarted = hrtime(true);

        foreach ($this->checks as $check) {
            $name = $check->name();
            $registered[$name] = true;

            if ($this->deadlineSpent($runStarted)) {
                $result = HealthResult::down('Not run: the readiness deadline was spent.');
                $seconds = 0.0;
            } else {
                $started = hrtime(true);
                $result = self::probe($check);
                $seconds = (hrtime(true) - $started) / 1_000_000_000;

                if ($result->status === HealthStatus::Up && $this->deadlineSpent($runStarted)) {
                    $result = HealthResult::down('The probe answered after the readiness deadline.');
                }
            }

            $outcome = new CheckOutcome(
                $name,
                $check->isCritical() || in_array($name, $this->required, true),
                $result,
                $seconds,
            );
            $outcomes[] = $outcome;

            $this->metrics?->observe(self::DURATION_METRIC, $seconds, ['check' => $name]);
            $this->metrics?->gauge(self::UP_METRIC, $outcome->isUp() ? 1.0 : 0.0, ['check' => $name]);
        }

        $missing = [];
        foreach ($this->required as $name) {
            if (array_key_exists($name, $registered)) {
                continue;
            }

            $missing[] = $name;
        }

        return new ReadinessReport($outcomes, $missing);
    }

    private function deadlineSpent(int|float $runStarted): bool
    {
        return (
            $this->deadlineSeconds !== null
            && ((hrtime(true) - $runStarted) / 1_000_000_000) >= $this->deadlineSeconds
        );
    }

    private static function probe(HealthCheckInterface $check): HealthResult
    {
        try {
            return $check->check();
        } catch (Throwable $e) {
            // The contract forbids throwing; a probe that throws anyway counts as down (fail-closed).
            return HealthResult::down('The probe threw ' . $e::class . '.');
        }
    }
}
