<?php

namespace Touch\Data;

use Attribute;
use CuyZ\Valinor\Mapper\AsConverter;
use finfo;
use LogicException;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * The file must be of one of these types, such as `image/png`, told by its content: the name and the type that the
 * client sends are not looked at.
 *
 * Only for UploadedFileInterface properties (also the nullable ones): Valinor silently ignores it on any other type,
 * such as a list. A default value is not checked.
 *
 * @api
 */
#[AsConverter]
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class MediaType
{
    /** How much of the file is read to tell its type. */
    private const int SAMPLE = 1024 * 1024;

    /** @var array<array-key, string> */
    private readonly array $types;

    public function __construct(string ...$types)
    {
        if ($types === []) {
            throw new LogicException('#[MediaType] needs at least one type, such as image/png');
        }
        $this->types = $types;
    }

    /** @param callable(UploadedFileInterface): UploadedFileInterface $next */
    public function map(UploadedFileInterface $file, callable $next): UploadedFileInterface
    {
        // First, so that only a file that was uploaded well is read.
        $file = $next($file);
        $type = (new finfo(FILEINFO_MIME_TYPE))->buffer($this->sample($file->getStream()));

        if (!in_array($type, $this->types, true)) {
            throw new InvalidData('Must be a file of type: ' . implode(', ', $this->types) . '.');
        }

        return $file;
    }

    /**
     * The start of the file. The stream is left at the beginning, so that the route gets the whole file.
     *
     * @throws RuntimeException when the stream cannot go back to the beginning: reading it would leave the route
     *     without the file. The files of PHP can.
     */
    private function sample(StreamInterface $stream): string
    {
        if (!$stream->isSeekable()) {
            throw new RuntimeException('#[MediaType] needs to go back to the beginning of the file: its stream cannot');
        }
        $stream->rewind();

        // A stream may give less than asked for in each read.
        $sample = '';
        while (strlen($sample) < self::SAMPLE && !$stream->eof()) {
            $chunk = $stream->read(self::SAMPLE - strlen($sample));
            if ($chunk === '') {
                break;
            }
            $sample .= $chunk;
        }

        $stream->rewind();

        return $sample;
    }
}
