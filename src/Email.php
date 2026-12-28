<?php

namespace Touch\Data;

use Attribute;
use CuyZ\Valinor\Mapper\AsConverter;

/**
 * The string must be an email address.
 *
 * Only for string properties (also `?string` and `non-empty-string`): Valinor silently ignores it on any other type,
 * such as a list. A default value is not checked.
 *
 * @api
 */
#[AsConverter]
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Email
{
    // The template is what makes Valinor apply the rule to `non-empty-string` too: with a plain `string` as return
    // type it would skip it without a word.
    /**
     * @template T of string
     * @param T $value
     * @param callable(T): T $next
     * @return T
     */
    public function map(string $value, callable $next): string
    {
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidData('Must be a valid email address.');
        }

        return $next($value);
    }
}
