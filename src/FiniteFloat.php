<?php

namespace Touch\Data;

/**
 * Rejects INF, which `1e400` gives in JSON and in text, for every float: registered as a converter of Valinor.
 *
 * @internal
 */
final class FiniteFloat
{
    // The value is mixed because text is not a float yet: it is checked once $next has converted it. The return type
    // is in the docblock only, so that an int of an `int|float` stays an int.
    /**
     * @param callable(mixed): mixed $next
     * @return float
     */
    public static function check(mixed $value, callable $next): mixed
    {
        $result = $next($value);
        if (is_float($result) && !is_finite($result)) {
            throw new InvalidData('Must be a finite number.');
        }

        return $result;
    }
}
