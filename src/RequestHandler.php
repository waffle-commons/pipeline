<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The pipeline execution engine (Chain of Responsibility Pattern).
 *
 * It consumes the middleware stack one by one.
 * Once the stack is empty, it executes the "fallback handler" (usually the controller).
 *
 * Every layer shares the same immutable queue and only moves a position forward, so a request through
 * n middleware does O(n) work, not a copy of the remaining queue at each layer.
 */
final readonly class RequestHandler implements RequestHandlerInterface
{
    /** @var list<MiddlewareInterface> */
    private array $middlewareQueue;

    /**
     * @param array<int, MiddlewareInterface> $middlewareQueue
     * @param RequestHandlerInterface $fallbackHandler The terminal handler (e.g., Controller Dispatcher)
     * @param int<0, max> $offset The position of the next middleware to run.
     */
    public function __construct(
        array $middlewareQueue,
        private RequestHandlerInterface $fallbackHandler,
        private int $offset = 0,
    ) {
        // O(1) for a list (PHP returns the same array), which is what every inner layer passes.
        $this->middlewareQueue = array_values($middlewareQueue);
    }

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $middleware = $this->middlewareQueue[$this->offset] ?? null;

        // 1. Past the end of the queue, we have traversed all middlewares.
        // We call the "fallback" handler (the core of the onion).
        if ($middleware === null) {
            return $this->fallbackHandler->handle($request);
        }

        // 2. The rest of the chain is the same queue, one position further (Immutability).
        $nextHandler = new self($this->middlewareQueue, $this->fallbackHandler, $this->offset + 1);

        // 3. Execute the middleware passing the next handler.
        // The middleware will decide whether to call $nextHandler->handle() or return a response directly.
        return $middleware->process($request, $nextHandler);
    }
}
