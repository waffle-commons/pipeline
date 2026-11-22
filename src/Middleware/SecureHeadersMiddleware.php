<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Adds the baseline security headers to every response: `X-Content-Type-Options`, `X-Frame-Options` and
 * `Content-Security-Policy`.
 *
 * A header the handler already set is kept as it is: a controller or an inner middleware that chose a
 * stricter policy (the HTML responses of the controller dispatcher carry `form-action` and `base-uri`) is
 * never replaced by this floor. The default policy is that same strict one, because `form-action` and
 * `base-uri` do not fall back to `default-src`.
 */
final readonly class SecureHeadersMiddleware implements MiddlewareInterface
{
    public const string DEFAULT_CONTENT_SECURITY_POLICY = "default-src 'self'; form-action 'self'; base-uri 'self'";

    public function __construct(
        private string $contentSecurityPolicy = self::DEFAULT_CONTENT_SECURITY_POLICY,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        foreach ([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => $this->contentSecurityPolicy,
        ] as $name => $value) {
            if ($response->hasHeader($name)) {
                continue;
            }

            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
