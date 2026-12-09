<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Exception;

use InvalidArgumentException;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;

/**
 * The trusted-host allow-list cannot be used as configured: a boot-time error, raised when the application
 * requires a filled list (production) and the resolved one holds no host.
 */
final class InvalidTrustedHostsException extends InvalidArgumentException implements WaffleExceptionInterface
{
    public static function empty(): self
    {
        return new self(
            'The trusted-host allow-list is empty, which disables Host validation: set `waffle.trusted_hosts`.',
        );
    }
}
