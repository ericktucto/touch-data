<?php

namespace Touch\Data;

use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\Tree\Message\NodeMessage;

/**
 * Turns the errors of Valinor into the ones of Touch: field => messages. Valinor's own messages are not used, because
 * they contain the value sent, which may be a password: ours are made from the code of the error and the expected type.
 *
 * @internal
 */
final class FieldErrors
{
    /**
     * @param string $root the field of an error of the whole object, such as `body`
     * @return array<string, list<string>>
     */
    public static function of(MappingError $error, string $root): array
    {
        $errors = [];
        foreach ($error->messages()->errors() as $message) {
            $field = self::field($message, $root);
            $text = self::message($message);
            // Several wrong keys of a list are one error of the list.
            if (!in_array($text, $errors[$field] ?? [], true)) {
                $errors[$field][] = $text;
            }
        }

        return $errors;
    }

    private static function field(NodeMessage $message, string $root): string
    {
        $path = $message->path();
        if (self::isOneLevelTooDeep($message)) {
            $path = $path === $message->name() ? '*root*' : substr($path, 0, -strlen(".{$message->name()}"));
        }

        return $path === '*root*' ? $root : $path;
    }

    /** Whether Valinor reports the error below the field that is wrong. */
    private static function isOneLevelTooDeep(NodeMessage $message): bool
    {
        // The last part of the path is a key chosen by the client, which does not belong in the answer.
        if (in_array($message->code(), ['invalid_list_key', 'invalid_array_key'], true)) {
            return true;
        }

        // An enum that receives [] or {} is reported on a `value` inside it. A property of a nested object that is
        // called `value`, is a choice of literals and is missing looks the same, and is reported on the object.
        return $message->name() === 'value'
            && str_ends_with($message->path(), '.value')
            && $message->sourceValue() === '*missing*'
            && self::literals(self::typeOf($message)) !== null;
    }

    private static function message(NodeMessage $message): string
    {
        $original = $message->originalMessage();
        if ($original instanceof InvalidData) {
            return $original->getMessage();
        }
        // These two come with no value, so they go before the check for a missing one.
        if ($message->code() === 'invalid_list_key') {
            return 'Must be a list.';
        }
        if ($message->code() === 'invalid_array_key') {
            return 'Has a key that is not valid.';
        }
        // How Valinor dumps a value that is not there, and a null.
        if (in_array($message->sourceValue(), ['*missing*', 'null'], true)) {
            return 'This field is required.';
        }

        return match ($message->code()) {
            'value_is_empty_list', 'value_is_empty_array' => 'Must not be empty.',
            default => self::expected(self::typeOf($message)),
        };
    }

    /** Valinor writes the type between backticks. */
    private static function typeOf(NodeMessage $message): string
    {
        return trim($message->type(), '`');
    }

    /**
     * Reads the type strings of Valinor 2.8, such as `int`, `null|int<18, max>`, `'user'|'admin'` or `list<Address>`:
     * check them again when upgrading Valinor.
     */
    private static function expected(string $type): string
    {
        if (str_starts_with($type, 'array{')) {
            return 'Must be an object.';
        }
        if (preg_match('/^(non-empty-)?(list|array|iterable)\b/', $type) === 1) {
            return 'Must be a list.';
        }

        $literals = self::literals($type);
        if ($literals !== null) {
            return 'Must be one of: ' . implode(', ', $literals) . '.';
        }
        $types = self::withoutNull($type);
        if (count($types) !== 1) {
            return 'Is not valid.';
        }
        if (preg_match('/^int<(.+), (.+)>$/', $types[0], $range) === 1) {
            return self::range($range[1], $range[2]);
        }

        return match ($types[0]) {
            'int' => 'Must be an integer.',
            'float' => 'Must be a number.',
            'string' => 'Must be a string.',
            'bool' => 'Must be true or false.',
            'non-empty-string' => 'Must be a non-empty string.',
            'positive-int' => 'Must be a positive integer.',
            'negative-int' => 'Must be a negative integer.',
            'non-negative-int' => 'Must be zero or a positive integer.',
            'non-positive-int' => 'Must be zero or a negative integer.',
            'DateTime', 'DateTimeImmutable', 'DateTimeInterface' => 'Must be a valid date.',
            default => 'Is not valid.',
        };
    }

    /** @return list<string> */
    private static function withoutNull(string $type): array
    {
        return array_values(array_diff(explode('|', $type), ['null']));
    }

    /** @return list<string>|null the choices of a type made of literals only, such as an enum, or null */
    private static function literals(string $type): ?array
    {
        $types = self::withoutNull($type);
        if (preg_grep('/^(\'.*\'|-?\d+)$/', $types) !== $types) {
            return null;
        }

        return array_map(fn(string $literal): string => trim($literal, "'"), $types);
    }

    private static function range(string $min, string $max): string
    {
        return match (true) {
            $min === 'min' => "Must be an integer of at most {$max}.",
            $max === 'max' => "Must be an integer of at least {$min}.",
            default => "Must be an integer between {$min} and {$max}.",
        };
    }
}
