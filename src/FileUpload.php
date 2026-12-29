<?php

namespace Touch\Data;

use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Lets only a file that was uploaded well reach an UploadedFileInterface: registered as converters of Valinor.
 *
 * @internal
 */
final class FileUpload
{
    /**
     * @throws InvalidData when the client can fix it
     * @throws RuntimeException when the server failed, which is a 500
     */
    public static function check(mixed $value): UploadedFileInterface
    {
        if (!$value instanceof UploadedFileInterface) {
            throw new InvalidData($value === null ? 'This field is required.' : 'Must be a file.');
        }

        return match ($value->getError()) {
            UPLOAD_ERR_OK => $value,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => throw new InvalidData('The file is too large.'),
            UPLOAD_ERR_PARTIAL => throw new InvalidData('The file was not uploaded completely.'),
            // Those are removed before, as not sent: this is only in case one gets here.
            UPLOAD_ERR_NO_FILE => throw new InvalidData('This field is required.'),
            UPLOAD_ERR_NO_TMP_DIR => throw self::failure('PHP has no temporary folder (UPLOAD_ERR_NO_TMP_DIR)'),
            UPLOAD_ERR_CANT_WRITE => throw self::failure('PHP could not write it to disk (UPLOAD_ERR_CANT_WRITE)'),
            UPLOAD_ERR_EXTENSION => throw self::failure('a PHP extension stopped it (UPLOAD_ERR_EXTENSION)'),
            default => throw self::failure("unknown upload error {$value->getError()}"),
        };
    }

    /**
     * Valinor calls check() with a null too, also for a `?UploadedFileInterface`. This lets that null through before
     * it reaches check(): Valinor only calls it where the type takes a null.
     *
     * @param callable(mixed): mixed $next
     */
    public static function orNull(mixed $value, callable $next): ?UploadedFileInterface
    {
        return $value === null ? null : $next($value);
    }

    private static function failure(string $reason): RuntimeException
    {
        return new RuntimeException("A file could not be uploaded: {$reason}");
    }
}
