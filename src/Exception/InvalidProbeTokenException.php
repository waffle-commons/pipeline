<?php

declare(strict_types=1);

namespace Waffle\Commons\Pipeline\Exception;

use InvalidArgumentException;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;
use Waffle\Commons\Utils\Security\KeyMaterial;

/**
 * The probe bearer token cannot be used as configured: a boot-time error, raised when the token is weaker than
 * the key-material rule every other secret follows ({@see KeyMaterial}). The message states the rule and never
 * repeats the token.
 */
final class InvalidProbeTokenException extends InvalidArgumentException implements WaffleExceptionInterface
{
    public static function weak(int $minimumBytes): self
    {
        return new self(sprintf(
            'The probe bearer token is weaker than %s; refusing to initialize the probe middleware.',
            KeyMaterial::rule($minimumBytes),
        ));
    }
}
