<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Pipeline\Middleware;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Waffle\Commons\Pipeline\Middleware\SecureHeadersMiddleware;
use WaffleTests\Commons\Pipeline\AbstractTestCase;

/**
 * The middleware is a floor: a weak value a handler (or a proxied upstream) set is raised to the baseline,
 * while a strict one is kept.
 */
#[CoversClass(SecureHeadersMiddleware::class)]
final class SecureHeadersFloorTest extends AbstractTestCase
{
    private const string DEFAULT_CSP = SecureHeadersMiddleware::DEFAULT_CONTENT_SECURITY_POLICY;

    public function testAProxiedResponseWithWeakValuesIsRaisedToTheFloor(): void
    {
        $proxied = new Psr17Factory()
            ->createResponse(200)
            ->withHeader('X-Frame-Options', 'ALLOWALL')
            ->withHeader('Content-Security-Policy', '')
            ->withHeader('X-Content-Type-Options', 'none');

        $response = $this->process($proxied);

        static::assertSame(['DENY'], $response->getHeader('X-Frame-Options'));
        static::assertSame([self::DEFAULT_CSP], $response->getHeader('Content-Security-Policy'));
        static::assertSame(['nosniff'], $response->getHeader('X-Content-Type-Options'));
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function frameOptions(): iterable
    {
        yield 'DENY kept' => [['DENY'], 'DENY'];
        yield 'SAMEORIGIN kept' => [['SAMEORIGIN'], 'SAMEORIGIN'];
        yield 'lower case normalised' => [['sameorigin'], 'SAMEORIGIN'];
        yield 'padded normalised' => [["\tdeny "], 'DENY'];
        yield 'ALLOWALL' => [['ALLOWALL'], 'DENY'];
        yield 'ALLOW-FROM' => [['ALLOW-FROM https://evil.example'], 'DENY'];
        yield 'empty' => [[''], 'DENY'];
        yield 'blank' => [['   '], 'DENY'];
        yield 'two values' => [['SAMEORIGIN', 'DENY'], 'DENY'];
        yield 'comma list' => [['SAMEORIGIN, ALLOWALL'], 'DENY'];
    }

    /**
     * @param list<string> $values
     */
    #[DataProvider('frameOptions')]
    public function testFrameOptionsKeepsOnlyDenyOrSameOrigin(array $values, string $expected): void
    {
        $response = $this->process(
            new Psr17Factory()
                ->createResponse(200)
                ->withHeader('x-frame-options', $values),
        );

        static::assertSame([$expected], $response->getHeader('X-Frame-Options'));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function contentTypeOptions(): iterable
    {
        yield 'none' => [['none']];
        yield 'empty' => [['']];
        yield 'upper case' => [['NOSNIFF']];
        yield 'two values' => [['nosniff', 'sniff']];
    }

    /**
     * @param list<string> $values
     */
    #[DataProvider('contentTypeOptions')]
    public function testContentTypeOptionsIsAlwaysNosniff(array $values): void
    {
        $response = $this->process(
            new Psr17Factory()
                ->createResponse(200)
                ->withHeader('X-CONTENT-TYPE-OPTIONS', $values),
        );

        static::assertSame(['nosniff'], $response->getHeader('X-Content-Type-Options'));
    }

    public function testTheControllersStricterPolicyIsKept(): void
    {
        $strict = "default-src 'none'; frame-ancestors 'none'";
        $response = $this->process(
            new Psr17Factory()
                ->createResponse(200)
                ->withHeader('content-security-policy', $strict),
        );

        static::assertSame([$strict], $response->getHeader('Content-Security-Policy'));
    }

    public function testABlankPolicyGetsTheDefault(): void
    {
        $response = $this->process(
            new Psr17Factory()
                ->createResponse(200)
                ->withHeader('Content-Security-Policy', ['  ', '']),
        );

        static::assertSame([self::DEFAULT_CSP], $response->getHeader('Content-Security-Policy'));
    }

    public function testSeveralPoliciesKeepOnlyTheNonEmptyOnes(): void
    {
        $response = $this->process(
            new Psr17Factory()
                ->createResponse(200)
                ->withHeader('Content-Security-Policy', ["default-src 'self'", '', "script-src 'none'"]),
        );

        static::assertSame(
            ["default-src 'self'", "script-src 'none'"],
            $response->getHeader('Content-Security-Policy'),
        );
    }

    private function process(ResponseInterface $handled): ResponseInterface
    {
        $handler = new readonly class($handled) implements RequestHandlerInterface {
            public function __construct(
                private ResponseInterface $response,
            ) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        return new SecureHeadersMiddleware()->process(new Psr17Factory()->createServerRequest('GET', '/'), $handler);
    }
}
