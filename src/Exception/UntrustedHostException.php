<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Exception;

use InvalidArgumentException;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;

/**
 * A request whose `Host` is missing or not on the trusted-host allow-list: a client error (HTTP 400, carried as
 * the exception code, which the error renderer uses as the status).
 *
 * The message is fixed and never repeats the client's `Host`; the rejected value is kept in `$host`, for a
 * log context only. It extends `InvalidArgumentException`, which the middleware threw before.
 */
final class UntrustedHostException extends InvalidArgumentException implements WaffleExceptionInterface
{
    public const int STATUS = 400;

    private function __construct(
        string $message,
        public private(set) string $host,
    ) {
        parent::__construct($message, self::STATUS);
    }

    public static function missing(): self
    {
        return new self('Missing Host header.', '');
    }

    public static function untrusted(string $host): self
    {
        return new self('Untrusted Host.', $host);
    }
}
