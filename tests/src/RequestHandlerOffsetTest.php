<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Pipeline;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Waffle\Commons\Pipeline\RequestHandler;

/**
 * The handler walks one shared, immutable queue by position instead of copying the rest of it at every layer.
 */
#[CoversClass(RequestHandler::class)]
final class RequestHandlerOffsetTest extends AbstractTestCase
{
    public function testStartsAtTheGivenPosition(): void
    {
        $log = new \ArrayObject();

        new RequestHandler(
            [$this->tag('a', $log), $this->tag('b', $log), $this->tag('c', $log)],
            $this->fallback(),
            1,
        )->handle($this->request());

        static::assertSame(['b', 'c'], $log->getArrayCopy());
    }

    public function testAQueueWithGapsInItsKeysRunsInOrder(): void
    {
        $log = new \ArrayObject();

        new RequestHandler([7 => $this->tag('a', $log), 2 => $this->tag('b', $log)], $this->fallback())->handle(
            $this->request(),
        );

        static::assertSame(['a', 'b'], $log->getArrayCopy());
    }

    /** @param \ArrayObject<int, string> $log */
    private function tag(string $name, \ArrayObject $log): MiddlewareInterface
    {
        return new readonly class($name, $log) implements MiddlewareInterface {
            /** @param \ArrayObject<int, string> $log */
            public function __construct(
                private string $name,
                private \ArrayObject $log,
            ) {}

            #[\Override]
            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler,
            ): ResponseInterface {
                $this->log->append($this->name);

                return $handler->handle($request);
            }
        };
    }

    private function fallback(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Psr17Factory()->createResponse(204);
            }
        };
    }

    private function request(): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest('GET', '/');
    }
}
