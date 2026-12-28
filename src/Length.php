<?php

namespace Touch\Data;

use Attribute;
use CuyZ\Valinor\Mapper\AsConverter;

/**
 * The string must have at least `min` and at most `max` characters (not bytes).
 *
 * Only for string properties (also `?string` and `non-empty-string`): Valinor silently ignores it on any other type,
 * such as a list. A default value is not checked.
 *
 * @api
 */
#[AsConverter]
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Length
{
    public function __construct(
        private readonly ?int $min = null,
        private readonly ?int $max = null,
    ) {}

    // See Email::map() for the template.
    /**
     * @template T of string
     * @param T $value
     * @param callable(T): T $next
     * @return T
     */
    public function map(string $value, callable $next): string
    {
        $length = mb_strlen($value);

        if ($this->min !== null && $length < $this->min) {
            throw new InvalidData("Must have at least {$this->characters($this->min)}.");
        }
        if ($this->max !== null && $length > $this->max) {
            throw new InvalidData("Must have at most {$this->characters($this->max)}.");
        }

        return $next($value);
    }

    private function characters(int $count): string
    {
        return $count === 1 ? '1 character' : "{$count} characters";
    }
}
