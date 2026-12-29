<?php

namespace Touch\Data;

use Attribute;
use CuyZ\Valinor\Mapper\AsConverter;
use LogicException;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The file must weigh at most this: bytes, or with `K`, `M` or `G` (of 1024, as in `php.ini`), such as `2M`.
 *
 * Only for UploadedFileInterface properties (also the nullable ones): Valinor silently ignores it on any other type,
 * such as a list. A default value is not checked.
 *
 * @api
 */
#[AsConverter]
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class MaxSize
{
    private readonly int $bytes;
    private readonly string $readable;

    public function __construct(string $size)
    {
        if (preg_match('/^(\d+)([KMG]?)$/Di', $size, $parts) !== 1) {
            throw new LogicException("The size of #[MaxSize] is not valid, use one such as 500K or 2M: {$size}");
        }
        $unit = strtoupper($parts[2]);
        $factor = match ($unit) {
            'K' => 1024,
            'M' => 1024 ** 2,
            'G' => 1024 ** 3,
            default => 1,
        };
        // The zeros on the left go first: the filter does not take them.
        $number = filter_var(ltrim($parts[1], '0') ?: '0', FILTER_VALIDATE_INT);
        if ($number === false || $number > intdiv(PHP_INT_MAX, $factor)) {
            throw new LogicException("The size of #[MaxSize] is too large: {$size}");
        }

        $this->bytes = $number * $factor;
        $this->readable = match (true) {
            $unit !== '' => "{$number} {$unit}B",
            $number === 1 => '1 byte',
            default => "{$number} bytes",
        };
    }

    /** @param callable(UploadedFileInterface): UploadedFileInterface $next */
    public function map(UploadedFileInterface $file, callable $next): UploadedFileInterface
    {
        // First, so that only a file that was uploaded well is checked.
        $file = $next($file);
        $size = $file->getSize() ?? $file->getStream()->getSize();

        // A file of unknown size does not pass: it could be of any size.
        if ($size === null || $size > $this->bytes) {
            throw new InvalidData("Must be at most {$this->readable}.");
        }

        return $file;
    }
}
