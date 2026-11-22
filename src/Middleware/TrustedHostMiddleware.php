<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Waffle\Commons\Pipeline\Exception\InvalidTrustedHostsException;
use Waffle\Commons\Pipeline\Exception\UntrustedHostException;

/**
 * PSR-15 middleware enforcing a trusted-host allowlist (Alpha 6 P0, RFC-003 §3.2).
 *
 * Mounted immediately after ErrorHandlerMiddleware and before CoreRoutingMiddleware, this
 * provides fail-fast rejection of Host Header Injection / Cache Poisoning attempts. An
 * empty allowlist disables the check (DEV convenience); production deployments MUST
 * configure `waffle.trusted_hosts`, and pass `allowEmpty: false` so that an empty list
 * fails the boot instead of silently disabling the check.
 *
 * On rejection an UntrustedHostException (an InvalidArgumentException, code 400) is thrown,
 * which the wrapping ErrorHandlerMiddleware + JsonErrorRenderer convert into an RFC 7807
 * HTTP 400 response. Its message never repeats the client's Host.
 */
final readonly class TrustedHostMiddleware implements MiddlewareInterface
{
    /**
     * @var list<string> Lowercased allowlist (computed once at construction).
     */
    private array $allowlist;

    /**
     * @param list<string> $trustedHosts Exact host strings; matched case-insensitively.
     *                                   Pass an empty list to disable the check.
     * @param bool         $allowEmpty   False refuses a list that holds no host (production).
     *
     * @throws InvalidTrustedHostsException When `$allowEmpty` is false and no entry names a host.
     */
    public function __construct(array $trustedHosts, bool $allowEmpty = true)
    {
        if (!$allowEmpty && array_filter($trustedHosts, static fn(string $host): bool => trim($host) !== '') === []) {
            throw InvalidTrustedHostsException::empty();
        }

        $this->allowlist = array_values(array_map(strtolower(...), $trustedHosts));
    }

    /** @throws UntrustedHostException When the Host is missing or not on the allow-list. */
    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->allowlist === []) {
            return $handler->handle($request);
        }

        // PSR-7's UriInterface::getHost() returns the host without the port, lowercased.
        $host = $request->getUri()->getHost();

        if ($host === '') {
            throw UntrustedHostException::missing();
        }

        if (!in_array($host, $this->allowlist, strict: true)) {
            // The message names neither the allowlist nor the client's Host (information
            // disclosure, log injection); the rejected value rides on the exception.
            throw UntrustedHostException::untrusted($host);
        }

        return $handler->handle($request);
    }
}
