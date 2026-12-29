<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;

final class Item
{
    public function __construct(
        public readonly ?string $title = null,
        public readonly ?UploadedFileInterface $file = null,
    ) {}
}
