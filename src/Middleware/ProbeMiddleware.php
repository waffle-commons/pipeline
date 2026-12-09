<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Middleware;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Waffle\Commons\Pipeline\Exception\InvalidProbeTokenException;
use Waffle\Commons\Pipeline\Health\ReadinessProbe;
use Waffle\Commons\Pipeline\Health\ReadinessReport;
use Waffle\Commons\Utils\Security\KeyMaterial;

/**
 * Serves the orchestrator probes ([OPS-01], RFC-023 §3.2): `/healthz` (liveness) and `/readyz`
 * (readiness). Every other path passes straight through. Stateless.
 *
 * - `/healthz` answers 200 while the worker can serve a request; it never checks a dependency, or one
 *   database blip would restart every pod.
 * - `/readyz` runs the probes and answers 200 when ready, 503 otherwise.
 * - The public body is minimal (`{"status":"ok"}` or `{"status":"unavailable"}`): dependency topology is
 *   reconnaissance data. The per-probe report goes only to the bearer token or an allow-listed
 *   `REMOTE_ADDR`, the access rule of `/waffle-metrics`.
 * - The IP allow-list trusts the TCP peer (`REMOTE_ADDR`) alone. Behind a reverse proxy or a sidecar on the
 *   same host, that peer is the proxy for every client, so a request that carries a proxy-forwarding header
 *   is never authorised by its IP; it needs the bearer token. A proxy that adds no such header still makes
 *   every client the proxy: there, configure the token and leave the allow-list empty.
 *
 * Mount it before `TrustedHostMiddleware` (RFC-023 §5.2): kubelet probes carry the pod IP as `Host`. During
 * a shutdown, the drain marker makes `/readyz` answer 503 while every other path is still served
 * (RFC-023 §5.1).
 */
final readonly class ProbeMiddleware implements MiddlewareInterface
{
    public const string LIVENESS_PATH = '/healthz';

    public const string READINESS_PATH = '/readyz';

    /** The fewest bytes of key material a bearer token must carry, under the rule every other secret follows. */
    public const int MIN_TOKEN_BYTES = 32;

    /** Headers a proxy adds to a request it forwards: their presence means the peer is not the client. */
    private const array FORWARDING_HEADERS = [
        'Forwarded',
        'X-Forwarded-For',
        'X-Real-IP',
        'X-Forwarded-Host',
        'X-Forwarded-Proto',
    ];

    /**
     * @param ?string $bearerToken The token that gets the per-probe report; `null` (the default) disables
     *        token access, leaving only the IP allow-list. It must pass {@see KeyMaterial::isStrong()} with
     *        `MIN_TOKEN_BYTES`: `openssl rand -hex 32` does, 32 hex characters (16 bytes) do not.
     * @param list<string> $allowedIps Exact `REMOTE_ADDR` values that get the per-probe report.
     *
     * @throws InvalidProbeTokenException A token the key-material rule refuses, the empty token included.
     */
    public function __construct(
        private ReadinessProbe $readiness,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        #[\SensitiveParameter]
        private ?string $bearerToken = null,
        private array $allowedIps = [],
    ) {
        if ($bearerToken !== null && !KeyMaterial::isStrong($bearerToken, self::MIN_TOKEN_BYTES)) {
            throw InvalidProbeTokenException::weak(self::MIN_TOKEN_BYTES);
        }
    }

    /** @throws \InvalidArgumentException From the PSR-17 factories on an invalid status code or stream. */
    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();

        if ($path === self::LIVENESS_PATH) {
            return $this->json(200, '{"status":"ok"}');
        }

        if ($path !== self::READINESS_PATH) {
            return $handler->handle($request);
        }

        $report = $this->readiness->run();
        $ready = $report->isReady();

        return $this->json(
            $ready ? 200 : 503,
            $this->authorised($request) ? self::detailedBody($report, $ready) : self::publicBody($ready),
        );
    }

    private static function publicBody(bool $ready): string
    {
        return $ready ? '{"status":"ok"}' : '{"status":"unavailable"}';
    }

    private static function detailedBody(ReadinessReport $report, bool $ready): string
    {
        $checks = [];
        foreach ($report->outcomes as $outcome) {
            $checks[$outcome->name] = [
                'status' => $outcome->result->status->value,
                'critical' => $outcome->critical,
                'duration_ms' => round($outcome->durationSeconds * 1000, 3),
                'detail' => $outcome->result->detail,
            ];
        }

        $json = json_encode(
            [
                'status' => $ready ? 'ok' : 'unavailable',
                'draining' => $report->draining,
                'checks' => $checks,
                'missing' => $report->missing,
            ],
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION,
        );

        return $json === false ? self::publicBody($ready) : $json;
    }

    private function json(int $status, string $body): ResponseInterface
    {
        return $this->responseFactory
            ->createResponse($status)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withBody($this->streamFactory->createStream($body));
    }

    private function authorised(ServerRequestInterface $request): bool
    {
        if ($this->bearerToken !== null) {
            $presented = $request->getHeaderLine('Authorization');
            if ($presented !== '' && hash_equals('Bearer ' . $this->bearerToken, $presented)) {
                return true;
            }
        }

        if ($this->allowedIps === [] || self::forwarded($request)) {
            return false;
        }

        $remote = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($remote) && in_array($remote, $this->allowedIps, true);
    }

    private static function forwarded(ServerRequestInterface $request): bool
    {
        foreach (self::FORWARDING_HEADERS as $header) {
            if ($request->hasHeader($header)) {
                return true;
            }
        }

        return false;
    }
}
