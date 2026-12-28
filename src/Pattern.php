<?php

namespace Touch\Data;

use Attribute;
use CuyZ\Valinor\Mapper\AsConverter;
use LogicException;

/**
 * The string must match the regular expression, such as `/^[a-z]+$/`. Anchor it with `^` and `$` to check the whole
 * string.
 *
 * Only for string properties (also `?string` and `non-empty-string`): Valinor silently ignores it on any other type,
 * such as a list. A default value is not checked.
 *
 * @api
 */
#[AsConverter]
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Pattern
{
    /** @param non-empty-string $regex */
    public function __construct(private readonly string $regex)
    {
        // A bug of the program: without this, every value would be answered as not valid.
        if (@preg_match($regex, '') === false) {
            throw new LogicException("The regular expression of #[Pattern] is not valid: {$regex}");
        }
    }

    // See Email::map() for the template.
    /**
     * @template T of string
     * @param T $value
     * @param callable(T): T $next
     * @return T
     */
    public function map(string $value, callable $next): string
    {
        if (preg_match($this->regex, $value) !== 1) {
            throw new InvalidData('Does not have the expected format.');
        }

        return $next($value);
    }
}
