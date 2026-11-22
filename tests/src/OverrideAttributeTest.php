<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Pipeline;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Waffle\Commons\Pipeline\CoreRoutingMiddleware;
use Waffle\Commons\Pipeline\Middleware\ProbeMiddleware;
use Waffle\Commons\Pipeline\Middleware\SecureHeadersMiddleware;
use Waffle\Commons\Pipeline\Middleware\TrustedHostMiddleware;
use Waffle\Commons\Pipeline\MiddlewareStack;
use Waffle\Commons\Pipeline\RequestHandler;

/**
 * Every method that implements an interface method carries `#[\Override]` (AGENTS.md §1): the attribute is what
 * turns a renamed interface method into a compile-time error instead of a dead method.
 */
final class OverrideAttributeTest extends AbstractTestCase
{
    /** @return iterable<string, array{class-string}> */
    public static function implementations(): iterable
    {
        foreach ([
            CoreRoutingMiddleware::class,
            MiddlewareStack::class,
            RequestHandler::class,
            ProbeMiddleware::class,
            SecureHeadersMiddleware::class,
            TrustedHostMiddleware::class,
        ] as $class) {
            yield $class => [$class];
        }
    }

    /** @param class-string $class */
    #[DataProvider('implementations')]
    public function testEveryImplementingMethodCarriesOverride(string $class): void
    {
        $reflection = new ReflectionClass($class);
        $missing = [];

        foreach ($reflection->getInterfaces() as $interface) {
            foreach ($interface->getMethods() as $declared) {
                $method = $reflection->getMethod($declared->getName());
                if ($method->getAttributes(\Override::class) !== []) {
                    continue;
                }

                $missing[] = $method->getName();
            }
        }

        static::assertSame([], $missing);
    }
}
