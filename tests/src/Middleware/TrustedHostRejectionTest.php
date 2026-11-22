<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Pipeline\Middleware;

use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;
use Waffle\Commons\Pipeline\Exception\InvalidTrustedHostsException;
use Waffle\Commons\Pipeline\Exception\UntrustedHostException;
use Waffle\Commons\Pipeline\Middleware\TrustedHostMiddleware;
use WaffleTests\Commons\Pipeline\AbstractTestCase;

/**
 * A rejected Host is a client error with its own type and a fixed message; an empty allow-list can be refused
 * at construction, so a production boot fails closed.
 */
#[CoversClass(TrustedHostMiddleware::class)]
#[CoversClass(UntrustedHostException::class)]
#[CoversClass(InvalidTrustedHostsException::class)]
final class TrustedHostRejectionTest extends AbstractTestCase
{
    public function testAnUntrustedHostIsABadRequestThatKeepsTheHostOutOfTheMessage(): void
    {
        try {
            new TrustedHostMiddleware(['trusted.example'])->process(
                $this->request('http://evil.example/'),
                $this->unreachable(),
            );
            static::fail('The untrusted Host was served.');
        } catch (UntrustedHostException $e) {
            static::assertInstanceOf(InvalidArgumentException::class, $e);
            static::assertInstanceOf(WaffleExceptionInterface::class, $e);
            static::assertSame(400, $e->getCode());
            static::assertSame('Untrusted Host.', $e->getMessage());
            static::assertStringNotContainsString('evil.example', $e->getMessage());
            static::assertSame('evil.example', $e->host);
        }
    }

    public function testAMissingHostIsABadRequest(): void
    {
        try {
            new TrustedHostMiddleware(['trusted.example'])->process($this->request('/'), $this->unreachable());
            static::fail('The request without a Host was served.');
        } catch (UntrustedHostException $e) {
            static::assertSame(400, $e->getCode());
            static::assertSame('Missing Host header.', $e->getMessage());
            static::assertSame('', $e->host);
        }
    }

    /** @param list<string> $hosts */
    #[TestWith([[]])]
    #[TestWith([['']])]
    #[TestWith([[' ', "\t"]])]
    public function testRefusesAnEmptyAllowListWhenOneIsRequired(array $hosts): void
    {
        $this->expectException(InvalidTrustedHostsException::class);
        $this->expectExceptionMessage('The trusted-host allow-list is empty');

        new TrustedHostMiddleware($hosts, allowEmpty: false);
    }

    public function testAcceptsAFilledAllowListWhenOneIsRequired(): void
    {
        $response = new Psr17Factory()->createResponse(204);
        $handler = new readonly class($response) implements RequestHandlerInterface {
            public function __construct(
                private ResponseInterface $response,
            ) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        $middleware = new TrustedHostMiddleware(['trusted.example'], allowEmpty: false);

        static::assertSame($response, $middleware->process($this->request('http://trusted.example/'), $handler));
    }

    private function request(string $uri): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest('GET', $uri);
    }

    private function unreachable(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new \LogicException('A rejected request must not reach the application.');
            }
        };
    }
}
