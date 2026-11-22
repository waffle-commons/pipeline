<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Pipeline\Middleware;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Waffle\Commons\Pipeline\Middleware\SecureHeadersMiddleware;
use WaffleTests\Commons\Pipeline\AbstractTestCase;

/**
 * The middleware fills in the security headers a response lacks and never replaces one the handler set.
 */
#[CoversClass(SecureHeadersMiddleware::class)]
final class SecureHeadersPreservationTest extends AbstractTestCase
{
    public function testKeepsTheStricterPolicyTheHandlerSet(): void
    {
        $strict = "default-src 'self'; form-action 'self'; base-uri 'self'";
        $handled = new Psr17Factory()
            ->createResponse(200)
            ->withHeader('Content-Security-Policy', $strict)
            ->withHeader('X-Frame-Options', 'SAMEORIGIN');

        $response = new SecureHeadersMiddleware()->process($this->request(), $this->handler($handled));

        static::assertSame([$strict], $response->getHeader('Content-Security-Policy'));
        static::assertSame(['SAMEORIGIN'], $response->getHeader('X-Frame-Options'));
        static::assertSame(['nosniff'], $response->getHeader('X-Content-Type-Options'));
    }

    public function testTheDefaultPolicyCoversFormActionAndBaseUri(): void
    {
        $response = new SecureHeadersMiddleware()->process(
            $this->request(),
            $this->handler(new Psr17Factory()->createResponse(200)),
        );

        static::assertSame(
            "default-src 'self'; form-action 'self'; base-uri 'self'",
            $response->getHeaderLine('Content-Security-Policy'),
        );
        static::assertSame('DENY', $response->getHeaderLine('X-Frame-Options'));
        static::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
    }

    private function request(): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest('GET', '/');
    }

    private function handler(ResponseInterface $response): RequestHandlerInterface
    {
        return new readonly class($response) implements RequestHandlerInterface {
            public function __construct(
                private ResponseInterface $response,
            ) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
    }
}
