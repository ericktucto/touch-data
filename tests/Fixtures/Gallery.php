<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;

final class Gallery
{
    /** @param list<UploadedFileInterface> $photos */
    public function __construct(
        public readonly array $photos = [],
        public readonly ?Portrait $profile = null,
    ) {}
}
