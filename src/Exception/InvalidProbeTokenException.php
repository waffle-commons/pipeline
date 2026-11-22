<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Exception;

use InvalidArgumentException;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;

/**
 * The probe bearer token cannot be used as configured: a boot-time error, raised when the token is shorter
 * than the floor every other secret enforces. The message never repeats the token.
 */
final class InvalidProbeTokenException extends InvalidArgumentException implements WaffleExceptionInterface
{
    public static function tooShort(int $minimumBytes): self
    {
        return new self(sprintf(
            'The probe bearer token is shorter than %d bytes; refusing to initialize the probe middleware.',
            $minimumBytes,
        ));
    }
}
