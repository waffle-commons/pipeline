<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Enforces a floor of security headers on every response: `X-Content-Type-Options`, `X-Frame-Options` and
 * `Content-Security-Policy`. The floor holds whoever set the header first, a controller or a proxied upstream.
 *
 * - `X-Content-Type-Options` is always `nosniff`; any other value is replaced.
 * - `X-Frame-Options` keeps a single `DENY` or `SAMEORIGIN` (case-insensitive, trimmed, written upper case);
 *   anything else (`ALLOWALL`, `ALLOW-FROM`, an empty value, several values) becomes `DENY`.
 * - `Content-Security-Policy`: a non-empty policy on the response is trusted as the application's own choice
 *   and kept (a controller's stricter policy, such as the `form-action` and `base-uri` one of the controller
 *   dispatcher, is never replaced). Empty values are dropped; when none is left, the default applies. The
 *   middleware does not judge whether a non-empty policy is stricter than its default.
 *
 * The default policy is the strict one, because `form-action` and `base-uri` do not fall back to `default-src`.
 */
final readonly class SecureHeadersMiddleware implements MiddlewareInterface
{
    public const string DEFAULT_CONTENT_SECURITY_POLICY = "default-src 'self'; form-action 'self'; base-uri 'self'";

    private const string CONTENT_TYPE_OPTIONS = 'X-Content-Type-Options';
    private const string FRAME_OPTIONS = 'X-Frame-Options';
    private const string CONTENT_SECURITY_POLICY = 'Content-Security-Policy';
    private const string FRAME_OPTIONS_DEFAULT = 'DENY';

    /** @var list<string> */
    private const array FRAME_OPTIONS_ALLOWED = ['DENY', 'SAMEORIGIN'];

    public function __construct(
        private string $contentSecurityPolicy = self::DEFAULT_CONTENT_SECURITY_POLICY,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        return $response
            ->withHeader(self::CONTENT_TYPE_OPTIONS, 'nosniff')
            ->withHeader(self::FRAME_OPTIONS, $this->frameOptions($response->getHeader(self::FRAME_OPTIONS)))
            ->withHeader(
                self::CONTENT_SECURITY_POLICY,
                $this->contentSecurityPolicy($response->getHeader(self::CONTENT_SECURITY_POLICY)),
            );
    }

    /**
     * @param array<array-key, string> $values
     */
    private function frameOptions(array $values): string
    {
        if (1 !== \count($values)) {
            return self::FRAME_OPTIONS_DEFAULT;
        }

        $value = strtoupper(trim((string) reset($values)));

        return \in_array($value, self::FRAME_OPTIONS_ALLOWED, true) ? $value : self::FRAME_OPTIONS_DEFAULT;
    }

    /**
     * @param array<array-key, string> $values
     *
     * @return string|non-empty-list<string>
     */
    private function contentSecurityPolicy(array $values): string|array
    {
        $policies = array_values(array_filter($values, static fn(string $value): bool => '' !== trim($value)));

        return [] === $policies ? $this->contentSecurityPolicy : $policies;
    }
}
